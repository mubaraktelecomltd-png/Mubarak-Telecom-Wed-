package com.example.data

enum class MainTab(val routeKey: String) {
    PORTAL("portal"),
    ALERTS("alerts"),
    SETUP("setup"),
}

enum class StartPageOption(val url: String, val key: String) {
    LOGIN(PortalConfig.LOGIN_URL, "login"),
    HOME(PortalConfig.HOME_URL, "home"),
    ;

    companion object {
        fun fromKey(key: String?): StartPageOption {
            return entries.firstOrNull { it.key == key } ?: LOGIN
        }
    }
}

data class PushAlertItem(
    val id: String,
    val title: String,
    val body: String,
    val targetUrl: String,
    val timestampMillis: Long,
    val isRead: Boolean = false,
    val isTest: Boolean = false,
)

enum class FcmConfigStatus {
    CONFIGURED,
    PENDING_CONFIG,
}

data class PortalHeaderState(
    val brandTitle: String = "",
    val avatarUrl: String? = null,
    val logoUrl: String? = null,
    val unreadNoticeCount: Int = 0,
    val pendingDashboardModal: String? = null,
)

data class PortalUiState(
    val activeTab: MainTab = MainTab.PORTAL,
    val pendingWebUrl: String? = null,
    val currentPageUrl: String = PortalConfig.LOGIN_URL,
    val currentPageTitle: String = PortalConfig.ALLOWED_HOST,
    val isLoadingPage: Boolean = true,
    val pageProgress: Int = 0,
    val canGoBack: Boolean = false,
    val canGoForward: Boolean = false,
    val hasLoadError: Boolean = false,
    val errorMessage: String? = null,
    val hasNotificationPermission: Boolean = false,
    val fcmStatus: FcmConfigStatus = FcmConfigStatus.PENDING_CONFIG,
    val fcmToken: String? = null,
    val isRefreshingToken: Boolean = false,
    val startPage: StartPageOption = StartPageOption.LOGIN,
    val alerts: List<PushAlertItem> = emptyList(),
    val isBiometricSupported: Boolean = false,
    val isBiometricLockEnabled: Boolean = false,
    val biometricPromptShown: Boolean = false,
    val isAppLocked: Boolean = false,
    val showEnableBiometricDialog: Boolean = false,
    val biometricError: String? = null,
    val headerState: PortalHeaderState = PortalHeaderState(),
) {
    val unreadAlertCount: Int
        get() = alerts.count { !it.isRead }
}
