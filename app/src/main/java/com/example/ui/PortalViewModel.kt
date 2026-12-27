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

    init {
        viewModelScope.launch {
            store.fcmTokenFlow.collect { savedToken ->
                if (!savedToken.isNullOrBlank()) {
                    _uiState.update { it.copy(fcmToken = savedToken) }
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
            store.biometricLockEnabledFlow.collect { enabled ->
                val supported = BiometricHelper.canAuthenticate(app)
                // Do NOT force-lock on cold start before reaching an authenticated page;
                // the portal's own /user/login and /user/pin-verify screens handle initial auth.
                _uiState.update {
                    it.copy(
                        isBiometricSupported = supported,
                        isBiometricLockEnabled = enabled,
                        isAppLocked = if (!enabled || !supported) false else it.isAppLocked,
                    )
                }
            }
        }
        viewModelScope.launch {
            store.biometricPromptShownFlow.collect { shown ->
                _uiState.update { it.copy(biometricPromptShown = shown) }
            }
        }
        refreshEnvironmentStatus(fetchToken = true)
    }

    fun refreshEnvironmentStatus(fetchToken: Boolean = false) {
        val hasPerm = NotificationHelper.hasNotificationPermission(app)
        val fcmStatus = NotificationHelper.getFcmConfigStatus(app)
        val biometricSupported = BiometricHelper.canAuthenticate(app)
        _uiState.update {
            it.copy(
                hasNotificationPermission = hasPerm,
                fcmStatus = fcmStatus,
                isBiometricSupported = biometricSupported,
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
        val cleanBrand = brandTitle.trim().take(48)
        val cleanAvatar = avatarUrl?.trim()?.takeIf { it.startsWith("https://") }
        val cleanLogo = logoUrl?.trim()?.takeIf { it.startsWith("https://") }
        val safeUnread = unreadCount.coerceIn(0, 999)
        _uiState.update { state ->
            val current = state.headerState
            state.copy(
                headerState = current.copy(
                    brandTitle = cleanBrand.ifBlank { current.brandTitle },
                    avatarUrl = cleanAvatar ?: current.avatarUrl,
                    logoUrl = cleanLogo ?: current.logoUrl,
                    unreadNoticeCount = safeUnread,
                )
            )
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
        _uiState.update {
            it.copy(
                currentPageUrl = url,
                isLoadingPage = true,
                hasLoadError = false,
                errorMessage = null,
                isAppLocked = if (isAuthPage) false else it.isAppLocked,
                biometricError = if (isAuthPage) null else it.biometricError,
            )
        }
    }

    fun onPageFinished(url: String, title: String?, canGoBack: Boolean, canGoForward: Boolean) {
        val isAuthPage = PortalConfig.isAuthOrPublicPath(url)
        val shouldOfferBiometric = shouldPromptBiometricSetup(url)
        _uiState.update {
            it.copy(
                currentPageUrl = url,
                currentPageTitle = title?.takeIf { t -> t.isNotBlank() } ?: PortalConfig.ALLOWED_HOST,
                isLoadingPage = false,
                pageProgress = 100,
                canGoBack = canGoBack,
                canGoForward = canGoForward,
                isAppLocked = if (isAuthPage) false else it.isAppLocked,
                biometricError = if (isAuthPage) null else it.biometricError,
                showEnableBiometricDialog = if (shouldOfferBiometric) true else it.showEnableBiometricDialog,
            )
        }
    }

    private fun shouldPromptBiometricSetup(url: String): Boolean {
        val state = _uiState.value
        if (!state.isBiometricSupported || state.isBiometricLockEnabled || state.biometricPromptShown) {
            return false
        }
        return PortalConfig.isAuthenticatedPortalPath(url)
    }

    fun onAppBackgrounded() {
        backgroundedAtElapsed = SystemClock.elapsedRealtime()
    }

    fun onAppForegrounded() {
        val state = _uiState.value
        val elapsedAway = if (backgroundedAtElapsed > 0L) {
            SystemClock.elapsedRealtime() - backgroundedAtElapsed
        } else {
            0L
        }
        val onAuthenticatedDashboard = PortalConfig.isAuthenticatedPortalPath(state.currentPageUrl)
        val shouldRelock = elapsedAway >= BIOMETRIC_RELOCK_TIMEOUT_MS &&
            onAuthenticatedDashboard &&
            state.isBiometricLockEnabled &&
            BiometricHelper.canAuthenticate(app)
        if (shouldRelock) {
            _uiState.update {
                it.copy(
                    isAppLocked = true,
                    biometricError = null,
                )
            }
        }
    }

    fun unlockApp() {
        backgroundedAtElapsed = 0L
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
        viewModelScope.launch {
            store.setBiometricLockEnabled(true)
            store.setBiometricPromptShown(true)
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
        viewModelScope.launch {
            store.setBiometricPromptShown(true)
        }
        _uiState.update {
            it.copy(
                biometricPromptShown = true,
                showEnableBiometricDialog = false,
            )
        }
    }

    fun usePasswordFallback(): String {
        backgroundedAtElapsed = 0L
        _uiState.update {
            it.copy(
                isAppLocked = false,
                biometricError = null,
                pendingWebUrl = PortalConfig.LOGIN_URL,
            )
        }
        return PortalConfig.LOGIN_URL
    }

    companion object {
        private const val BIOMETRIC_RELOCK_TIMEOUT_MS = 30_000L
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
