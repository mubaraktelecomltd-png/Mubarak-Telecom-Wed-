package com.example.ui

import android.app.Application
import android.content.Intent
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
        refreshEnvironmentStatus()
    }

    fun refreshEnvironmentStatus() {
        val hasPerm = NotificationHelper.hasNotificationPermission(app)
        val fcmStatus = NotificationHelper.getFcmConfigStatus(app)
        _uiState.update {
            it.copy(
                hasNotificationPermission = hasPerm,
                fcmStatus = fcmStatus,
            )
        }
        if (fcmStatus == com.example.data.FcmConfigStatus.CONFIGURED) {
            refreshFcmToken()
        }
    }

    fun refreshFcmToken() {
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
            refreshEnvironmentStatus()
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

    fun onPageStarted(url: String) {
        _uiState.update {
            it.copy(
                currentPageUrl = url,
                isLoadingPage = true,
                hasLoadError = false,
                errorMessage = null,
            )
        }
    }

    fun onPageFinished(url: String, title: String?, canGoBack: Boolean, canGoForward: Boolean) {
        _uiState.update {
            it.copy(
                currentPageUrl = url,
                currentPageTitle = title?.takeIf { t -> t.isNotBlank() } ?: PortalConfig.ALLOWED_HOST,
                isLoadingPage = false,
                pageProgress = 100,
                canGoBack = canGoBack,
                canGoForward = canGoForward,
            )
        }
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
