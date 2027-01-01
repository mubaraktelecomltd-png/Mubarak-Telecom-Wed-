package com.example.ui

import android.app.Application
import android.content.Intent
import android.net.Uri
import android.os.SystemClock
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.example.MubkApplication
import com.example.R
import com.example.data.MainTab
import com.example.data.PortalConfig
import com.example.data.PortalUiState
import com.example.data.PushAlertItem
import com.example.data.StartPageOption
import com.example.notifications.NotificationHelper
import com.example.security.BiometricHelper
import com.example.security.BiometricInstallGuard
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.util.UUID

class PortalViewModel(application: Application) : AndroidViewModel(application) {

    private val app = application as MubkApplication
    private val store = app.portalStore

    private val _uiState = MutableStateFlow(PortalUiState())
    val uiState: StateFlow<PortalUiState> = _uiState.asStateFlow()

    private var backgroundedAtElapsed: Long = 0L
    private var biometricPromptDelayJob: Job? = null
    private var hasPromptedThisLoginSession: Boolean = false
    private var hasPassedAuthThisLaunch: Boolean = false
    private var isSplashCurrentlyVisible: Boolean = true

    init {
        viewModelScope.launch {
            store.fcmTokenFlow.collect { savedToken ->
                if (!savedToken.isNullOrBlank()) {
                    _uiState.update { it.copy(fcmToken = savedToken) }
                }
            }
        }
        viewModelScope.launch {
            store.siteBrandTitleFlow.collect { savedBrand ->
                if (!savedBrand.isNullOrBlank()) {
                    _uiState.update { state ->
                        if (state.headerState.brandTitle.isBlank()) {
                            state.copy(
                                headerState = state.headerState.copy(brandTitle = savedBrand)
                            )
                        } else {
                            state
                        }
                    }
                }
            }
        }
        viewModelScope.launch {
            store.siteLogoUrlFlow.collect { savedLogo ->
                if (!savedLogo.isNullOrBlank()) {
                    _uiState.update { state ->
                        if (state.headerState.logoUrl.isNullOrBlank()) {
                            state.copy(
                                headerState = state.headerState.copy(logoUrl = savedLogo)
                            )
                        } else {
                            state
                        }
                    }
                }
            }
        }
        viewModelScope.launch {
            store.userAvatarUrlFlow.collect { savedAvatar ->
                if (!savedAvatar.isNullOrBlank()) {
                    _uiState.update { state ->
                        if (state.headerState.avatarUrl.isNullOrBlank()) {
                            state.copy(
                                headerState = state.headerState.copy(avatarUrl = savedAvatar)
                            )
                        } else {
                            state
                        }
                    }
                }
            }
        }
        viewModelScope.launch {
            store.startPageFlow.collect { option ->
                _uiState.update { it.copy(startPage = option) }
            }
        }
        viewModelScope.launch {
            store.alertsFlow.collect { alerts ->
                _uiState.update { it.copy(alerts = alerts) }
            }
        }
        viewModelScope.launch {
            // Reset biometric state if this is a fresh install (guards against OEM cloud backup restores)
            val isExistingInstall = BiometricInstallGuard.ensureInstallMarker(app)
            if (!isExistingInstall) {
                store.resetBiometricForFreshInstall()
            }
            store.biometricPrefsFlow.collect { prefs ->
                val caps = BiometricHelper.getCapabilities(app)
                val currentUrl = _uiState.value.currentPageUrl
                val isAuthOrPay = PortalConfig.isAuthOrPublicPath(currentUrl) ||
                    PortalConfig.isPaymentGatewayUrl(currentUrl)
                val shouldColdLock = prefs.isEnabled &&
                    caps.canAuthenticate &&
                    !hasPassedAuthThisLaunch &&
                    !isAuthOrPay &&
                    PortalConfig.isAuthenticatedPortalPath(currentUrl)
                _uiState.update { state ->
                    state.copy(
                        isBiometricSupported = caps.canAuthenticate,
                        hasBiometricHardware = caps.hasHardware,
                        isBiometricEnrolled = caps.isEnrolled,
                        biometricStatusCode = caps.statusCode,
                        isBiometricLockEnabled = prefs.isEnabled,
                        biometricPromptCount = prefs.promptShownCount,
                        biometricPromptShown = prefs.legacyPromptShown ||
                            prefs.promptShownCount >= PortalConfig.MAX_BIOMETRIC_PROMPT_COUNT,
                        biometricPrefsLoaded = true,
                        isAppLocked = when {
                            !prefs.isEnabled || !caps.canAuthenticate -> false
                            shouldColdLock -> true
                            else -> state.isAppLocked
                        },
                    )
                }
                if (!prefs.isEnabled && !_uiState.value.isLoadingPage &&
                    PortalConfig.isDashboardUiInjectionAllowed(currentUrl)
                ) {
                    scheduleBiometricPromptAfterDashboard()
                }
            }
        }
        refreshEnvironmentStatus(fetchToken = true)
    }

    fun setSplashVisible(visible: Boolean) {
        if (isSplashCurrentlyVisible == visible) return
        isSplashCurrentlyVisible = visible
        if (visible) {
            biometricPromptDelayJob?.cancel()
            biometricPromptDelayJob = null
        } else {
            val state = _uiState.value
            if (
                !state.isLoadingPage &&
                !state.isAppLocked &&
                !state.isBiometricLockEnabled &&
                PortalConfig.isDashboardUiInjectionAllowed(state.currentPageUrl)
            ) {
                scheduleBiometricPromptAfterDashboard()
            }
        }
    }

    fun refreshEnvironmentStatus(fetchToken: Boolean = false) {
        val hasPerm = NotificationHelper.hasNotificationPermission(app)
        val fcmStatus = NotificationHelper.getFcmConfigStatus(app)
        val caps = BiometricHelper.getCapabilities(app)
        _uiState.update {
            it.copy(
                hasNotificationPermission = hasPerm,
                fcmStatus = fcmStatus,
                isBiometricSupported = caps.canAuthenticate,
                hasBiometricHardware = caps.hasHardware,
                isBiometricEnrolled = caps.isEnrolled,
                biometricStatusCode = caps.statusCode,
                isAppLocked = if (!caps.canAuthenticate) false else it.isAppLocked,
            )
        }
        if (fetchToken && fcmStatus == com.example.data.FcmConfigStatus.CONFIGURED) {
            refreshFcmToken(force = _uiState.value.fcmToken.isNullOrBlank())
        }
    }

    fun refreshFcmToken(force: Boolean = false) {
        // Reuse the single collected token instead of re-fetching on every click/service action
        if (!force && !_uiState.value.fcmToken.isNullOrBlank()) {
            return
        }
        if (_uiState.value.isRefreshingToken) {
            return
        }
        viewModelScope.launch {
            _uiState.update { it.copy(isRefreshingToken = true) }
            val status = NotificationHelper.getFcmConfigStatus(app)
            val fetchedToken = NotificationHelper.fetchFcmTokenIfConfigured(app)
            if (!fetchedToken.isNullOrBlank()) {
                store.saveFcmToken(fetchedToken)
            }
            _uiState.update {
                it.copy(
                    fcmStatus = status,
                    fcmToken = fetchedToken ?: it.fcmToken,
                    isRefreshingToken = false,
                )
            }
        }
    }

    fun onPermissionResult(granted: Boolean) {
        val effective = granted || NotificationHelper.hasNotificationPermission(app)
        _uiState.update { it.copy(hasNotificationPermission = effective) }
    }

    fun selectTab(tab: MainTab) {
        _uiState.update { it.copy(activeTab = tab) }
        if (tab == MainTab.SETUP || tab == MainTab.ALERTS) {
            refreshEnvironmentStatus(fetchToken = false)
        }
    }

    fun handleIncomingIntent(intent: Intent?) {
        if (intent == null) return
        val targetUrl = intent.getStringExtra(PortalConfig.EXTRA_TARGET_URL)
        val tabKey = intent.getStringExtra(PortalConfig.EXTRA_OPEN_TAB)
        val targetTab = MainTab.entries.firstOrNull { it.routeKey == tabKey }

        if (!targetUrl.isNullOrBlank() && PortalConfig.isTrustedPortalUrl(targetUrl)) {
            _uiState.update {
                it.copy(
                    activeTab = MainTab.PORTAL,
                    pendingWebUrl = targetUrl,
                )
            }
        } else if (targetTab != null) {
            _uiState.update { it.copy(activeTab = targetTab) }
        }
    }

    fun consumePendingWebUrl() {
        _uiState.update { it.copy(pendingWebUrl = null) }
    }

    fun updatePortalHeader(
        brandTitle: String,
        avatarUrl: String?,
        logoUrl: String?,
        unreadCount: Int,
    ) {
        val rawBrand = brandTitle.trim().take(48)
        val cleanBrand = rawBrand.takeIf {
            it.isNotBlank() && it.lowercase() !in FALLBACK_SITE_NAMES
        }.orEmpty()
        val cleanAvatar = avatarUrl?.trim()?.takeIf { it.startsWith("https://") && it.length <= 512 }
        val cleanLogo = logoUrl?.trim()?.takeIf { it.startsWith("https://") && it.length <= 512 }
        val previous = _uiState.value.headerState
        val brandChanged = cleanBrand.isNotBlank() && cleanBrand != previous.brandTitle
        val avatarChanged = cleanAvatar != null && cleanAvatar != previous.avatarUrl
        val logoChanged = cleanLogo != null && cleanLogo != previous.logoUrl
        _uiState.update { state ->
            val current = state.headerState
            state.copy(
                headerState = current.copy(
                    brandTitle = cleanBrand.ifBlank { current.brandTitle },
                    avatarUrl = cleanAvatar ?: current.avatarUrl,
                    logoUrl = cleanLogo ?: current.logoUrl,
                    unreadNoticeCount = if (unreadCount >= 0) {
                        unreadCount.coerceIn(0, 999)
                    } else {
                        current.unreadNoticeCount
                    },
                )
            )
        }
        if (brandChanged) {
            viewModelScope.launch {
                store.saveSiteBrandTitle(cleanBrand)
            }
        }
        if (avatarChanged && cleanAvatar != null) {
            viewModelScope.launch {
                store.saveUserAvatarUrl(cleanAvatar)
            }
        }
        if (logoChanged && cleanLogo != null) {
            viewModelScope.launch {
                store.saveSiteLogoUrl(cleanLogo)
            }
        }
    }

    fun clearHeaderAvatar() {
        _uiState.update { state ->
            state.copy(
                headerState = state.headerState.copy(avatarUrl = null)
            )
        }
        viewModelScope.launch {
            store.clearUserAvatarUrl()
        }
    }

    fun requestDashboardModal(modalKey: String) {
        _uiState.update { state ->
            state.copy(
                headerState = state.headerState.copy(pendingDashboardModal = modalKey)
            )
        }
    }

    fun consumePendingDashboardModal() {
        _uiState.update { state ->
            state.copy(
                headerState = state.headerState.copy(pendingDashboardModal = null)
            )
        }
    }

    fun onPageStarted(url: String) {
        val isAuthPage = PortalConfig.isAuthOrPublicPath(url)
        val isPaymentPage = PortalConfig.isPaymentGatewayUrl(url)
        if (isAuthPage || isPaymentPage) {
            biometricPromptDelayJob?.cancel()
            biometricPromptDelayJob = null
        }
        if (isAuthPage && isLoginOrPinUrl(url)) {
            hasPassedAuthThisLaunch = true
            hasPromptedThisLoginSession = false
            if (isAccountSwitchLoginUrl(url)) {
                clearHeaderAvatar()
            }
        }
        _uiState.update {
            it.copy(
                currentPageUrl = url,
                isLoadingPage = true,
                hasLoadError = false,
                errorMessage = null,
                isAppLocked = if (isAuthPage) false else it.isAppLocked,
                biometricError = if (isAuthPage) null else it.biometricError,
                showEnableBiometricDialog = if (isAuthPage || isPaymentPage) false else it.showEnableBiometricDialog,
            )
        }
    }

    fun onPageFinished(url: String, title: String?, canGoBack: Boolean, canGoForward: Boolean) {
        val isAuthPage = PortalConfig.isAuthOrPublicPath(url)
        val isPaymentPage = PortalConfig.isPaymentGatewayUrl(url)
        val caps = BiometricHelper.getCapabilities(app)
        val state = _uiState.value
        val shouldColdLock = !hasPassedAuthThisLaunch &&
            !isAuthPage &&
            !isPaymentPage &&
            PortalConfig.isAuthenticatedPortalPath(url) &&
            state.biometricPrefsLoaded &&
            state.isBiometricLockEnabled &&
            caps.canAuthenticate
        _uiState.update {
            it.copy(
                currentPageUrl = url,
                currentPageTitle = title?.takeIf { t -> t.isNotBlank() } ?: PortalConfig.ALLOWED_HOST,
                isLoadingPage = false,
                pageProgress = 100,
                canGoBack = canGoBack,
                canGoForward = canGoForward,
                isBiometricSupported = caps.canAuthenticate,
                hasBiometricHardware = caps.hasHardware,
                isBiometricEnrolled = caps.isEnrolled,
                biometricStatusCode = caps.statusCode,
                isAppLocked = when {
                    isAuthPage || !caps.canAuthenticate || !it.isBiometricLockEnabled -> false
                    shouldColdLock -> true
                    else -> it.isAppLocked
                },
                biometricError = if (isAuthPage) null else it.biometricError,
            )
        }
        if (PortalConfig.isDashboardUiInjectionAllowed(url) && !isPaymentPage && !shouldColdLock) {
            scheduleBiometricPromptAfterDashboard()
        }
    }

    private fun isLoginOrPinUrl(url: String): Boolean {
        val path = runCatching { Uri.parse(url).path.orEmpty().lowercase() }.getOrDefault("")
        return path == "/login" ||
            path.startsWith("/user/login") ||
            path.startsWith("/user/register") ||
            path.startsWith("/user/pin-verify") ||
            path.startsWith("/user/quick-pin-login")
    }

    private fun isAccountSwitchLoginUrl(url: String): Boolean {
        val path = runCatching { Uri.parse(url).path.orEmpty().lowercase() }.getOrDefault("")
        return path == "/login" ||
            path.startsWith("/user/login") ||
            path.startsWith("/user/register")
    }

    private fun canShowBiometricSetupPrompt(): Boolean {
        val state = _uiState.value
        if (isSplashCurrentlyVisible) return false
        if (!state.biometricPrefsLoaded) return false
        if (!state.isBiometricSupported) return false
        if (state.isBiometricLockEnabled) return false
        if (state.biometricPromptCount >= PortalConfig.MAX_BIOMETRIC_PROMPT_COUNT) return false
        if (hasPromptedThisLoginSession) return false
        if (state.isAppLocked) return false
        if (state.showEnableBiometricDialog) return false
        return PortalConfig.isDashboardUiInjectionAllowed(state.currentPageUrl) &&
            !PortalConfig.isPaymentGatewayUrl(state.currentPageUrl)
    }

    private fun scheduleBiometricPromptAfterDashboard() {
        if (!canShowBiometricSetupPrompt()) return
        biometricPromptDelayJob?.cancel()
        biometricPromptDelayJob = viewModelScope.launch {
            delay(BIOMETRIC_PROMPT_DELAY_MS)
            val freshCaps = BiometricHelper.getCapabilities(app)
            _uiState.update {
                it.copy(
                    isBiometricSupported = freshCaps.canAuthenticate,
                    hasBiometricHardware = freshCaps.hasHardware,
                    isBiometricEnrolled = freshCaps.isEnrolled,
                    biometricStatusCode = freshCaps.statusCode,
                )
            }
            if (!freshCaps.canAuthenticate || !canShowBiometricSetupPrompt()) return@launch
            hasPromptedThisLoginSession = true
            val newCount = store.incrementBiometricPromptCount()
            _uiState.update {
                it.copy(
                    biometricPromptCount = newCount,
                    biometricPromptShown = newCount >= PortalConfig.MAX_BIOMETRIC_PROMPT_COUNT,
                    showEnableBiometricDialog = true,
                )
            }
        }
    }

    fun onAppBackgrounded() {
        biometricPromptDelayJob?.cancel()
        biometricPromptDelayJob = null
        backgroundedAtElapsed = SystemClock.elapsedRealtime()
    }

    fun onAppForegrounded() {
        val caps = BiometricHelper.getCapabilities(app)
        val state = _uiState.value
        _uiState.update {
            it.copy(
                isBiometricSupported = caps.canAuthenticate,
                hasBiometricHardware = caps.hasHardware,
                isBiometricEnrolled = caps.isEnrolled,
                biometricStatusCode = caps.statusCode,
            )
        }
        val elapsedAway = if (backgroundedAtElapsed > 0L) {
            SystemClock.elapsedRealtime() - backgroundedAtElapsed
        } else {
            0L
        }
        val onAuthenticatedPage = PortalConfig.isAuthenticatedPortalPath(state.currentPageUrl) &&
            !PortalConfig.isPaymentGatewayUrl(state.currentPageUrl)
        val shouldRelock = elapsedAway >= BIOMETRIC_RELOCK_TIMEOUT_MS &&
            onAuthenticatedPage &&
            state.isBiometricLockEnabled &&
            caps.canAuthenticate
        if (shouldRelock) {
            biometricPromptDelayJob?.cancel()
            biometricPromptDelayJob = null
            _uiState.update {
                it.copy(
                    isAppLocked = true,
                    showEnableBiometricDialog = false,
                    biometricError = null,
                )
            }
        } else if (
            !state.isLoadingPage &&
            PortalConfig.isDashboardUiInjectionAllowed(state.currentPageUrl) &&
            !state.isBiometricLockEnabled
        ) {
            scheduleBiometricPromptAfterDashboard()
        }
    }

    fun unlockApp() {
        backgroundedAtElapsed = 0L
        hasPassedAuthThisLaunch = true
        _uiState.update {
            it.copy(
                isAppLocked = false,
                biometricError = null,
            )
        }
    }

    fun setBiometricError(message: String?) {
        _uiState.update { it.copy(biometricError = message) }
    }

    fun enableBiometricLock() {
        biometricPromptDelayJob?.cancel()
        biometricPromptDelayJob = null
        hasPassedAuthThisLaunch = true
        hasPromptedThisLoginSession = true
        BiometricInstallGuard.touchInstallMarker(app)
        viewModelScope.launch {
            store.markBiometricEnabledAndComplete()
        }
        _uiState.update {
            it.copy(
                isBiometricLockEnabled = true,
                biometricPromptShown = true,
                showEnableBiometricDialog = false,
                biometricError = null,
            )
        }
    }

    fun disableBiometricLock() {
        viewModelScope.launch {
            store.setBiometricLockEnabled(false)
        }
        _uiState.update {
            it.copy(
                isBiometricLockEnabled = false,
                isAppLocked = false,
                biometricError = null,
            )
        }
    }

    fun dismissEnableBiometricDialog() {
        biometricPromptDelayJob?.cancel()
        biometricPromptDelayJob = null
        hasPromptedThisLoginSession = true
        _uiState.update {
            it.copy(
                showEnableBiometricDialog = false,
            )
        }
    }

    fun usePasswordFallback(): String {
        backgroundedAtElapsed = 0L
        hasPassedAuthThisLaunch = true
        _uiState.update {
            it.copy(
                isAppLocked = false,
                biometricError = null,
                pendingWebUrl = PortalConfig.PIN_VERIFY_URL,
            )
        }
        return PortalConfig.PIN_VERIFY_URL
    }

    companion object {
        private const val BIOMETRIC_RELOCK_TIMEOUT_MS = 30_000L
        private const val BIOMETRIC_PROMPT_DELAY_MS = 1_800L
        private val FALLBACK_SITE_NAMES = setOf(
            "telecom server pro",
            "laravel",
            "dashboard",
            "home",
            "drive",
            "drive offer",
            "drive offers",
            "drive pack",
            "drive packs",
            "ড্রাইভ অফার",
            "ড্রাইভ প্যাক",
            "ড্রাইভ",
        )
    }

    fun onProgressChanged(progress: Int) {
        _uiState.update {
            it.copy(
                pageProgress = progress,
                isLoadingPage = progress < 100,
            )
        }
    }

    fun onNavStateChanged(canGoBack: Boolean, canGoForward: Boolean) {
        _uiState.update {
            it.copy(
                canGoBack = canGoBack,
                canGoForward = canGoForward,
            )
        }
    }

    fun onPageError(message: String?) {
        _uiState.update {
            it.copy(
                isLoadingPage = false,
                hasLoadError = true,
                errorMessage = message,
            )
        }
    }

    fun clearPageError() {
        _uiState.update { it.copy(hasLoadError = false, errorMessage = null) }
    }

    fun setStartPage(option: StartPageOption) {
        viewModelScope.launch {
            store.setStartPage(option)
        }
    }

    fun openAlertInPortal(item: PushAlertItem) {
        val safeUrl = PortalConfig.resolveTrustedUrlOrDefault(item.targetUrl)
        viewModelScope.launch {
            store.markAlertRead(item.id)
        }
        _uiState.update {
            it.copy(
                activeTab = MainTab.PORTAL,
                pendingWebUrl = safeUrl,
            )
        }
    }

    fun markAllAlertsRead() {
        viewModelScope.launch {
            store.markAllAlertsRead()
        }
    }

    fun deleteAlert(id: String) {
        viewModelScope.launch {
            store.deleteAlert(id)
        }
    }

    fun clearAlerts() {
        viewModelScope.launch {
            store.clearAlerts()
        }
    }

    fun sendTestNotification(): Boolean {
        val title = app.getString(R.string.test_notif_title)
        val body = app.getString(R.string.test_notif_body)
        val targetUrl = _uiState.value.startPage.url
        val alertId = "test-${UUID.randomUUID()}"

        val shown = NotificationHelper.showNotification(
            context = app,
            notificationId = alertId.hashCode(),
            title = title,
            body = body,
            targetUrl = targetUrl,
        )

        if (shown) {
            viewModelScope.launch {
                store.addAlert(
                    PushAlertItem(
                        id = alertId,
                        title = title,
                        body = body,
                        targetUrl = targetUrl,
                        timestampMillis = System.currentTimeMillis(),
                        isRead = false,
                        isTest = true,
                    )
                )
            }
        }
        _uiState.update {
            it.copy(hasNotificationPermission = NotificationHelper.hasNotificationPermission(app))
        }
        return shown
    }
}
