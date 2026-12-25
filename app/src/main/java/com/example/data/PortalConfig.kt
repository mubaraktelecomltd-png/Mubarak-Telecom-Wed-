package com.example.data

import android.net.Uri
import java.util.Locale

object PortalConfig {
    const val LOGIN_URL = "https://demo5.mubkbd.top/user/login"
    const val HOME_URL = "https://demo5.mubkbd.top/"
    const val ALLOWED_HOST = "demo5.mubkbd.top"
    const val ALLOWED_ROOT_DOMAIN = "mubkbd.top"
    const val DEFAULT_FCM_TOPIC = "all_users"
    const val NOTIFICATION_CHANNEL_ID = "mubk_alerts"
    const val FIREBASE_PROJECT_ID = "mubarak-digital"
    const val FIREBASE_PROJECT_NUMBER = "399900131273"
    const val FIREBASE_CONSOLE_URL = "https://console.firebase.google.com/project/mubarak-digital/messaging"
    const val EXTRA_TARGET_URL = "extra_target_url"
    const val EXTRA_OPEN_TAB = "extra_open_tab"
    const val MAX_STORED_ALERTS = 100

    fun isTrustedPortalUrl(rawUrl: String?): Boolean {
        if (rawUrl.isNullOrBlank()) return false
        val uri = runCatching { Uri.parse(rawUrl.trim()) }.getOrNull() ?: return false
        val scheme = uri.scheme?.lowercase(Locale.US) ?: return false
        val host = uri.host?.lowercase(Locale.US) ?: return false
        if (scheme != "https") return false
        return host == ALLOWED_ROOT_DOMAIN || host.endsWith(".$ALLOWED_ROOT_DOMAIN")
    }

    fun isExactPortalOrigin(rawUrl: String?): Boolean {
        if (rawUrl.isNullOrBlank()) return false
        val uri = runCatching { Uri.parse(rawUrl.trim()) }.getOrNull() ?: return false
        val scheme = uri.scheme?.lowercase(Locale.US) ?: return false
        val host = uri.host?.lowercase(Locale.US) ?: return false
        return scheme == "https" && host == ALLOWED_HOST
    }

    fun isSafeExternalUrl(rawUrl: String?): Boolean {
        if (rawUrl.isNullOrBlank()) return false
        val uri = runCatching { Uri.parse(rawUrl.trim()) }.getOrNull() ?: return false
        val scheme = uri.scheme?.lowercase(Locale.US) ?: return false
        return scheme == "https" || scheme == "http" || scheme == "tel" || scheme == "mailto"
    }

    fun resolveTrustedUrlOrDefault(rawUrl: String?): String {
        val trimmed = rawUrl?.trim().orEmpty()
        if (trimmed.isEmpty()) return LOGIN_URL
        if (trimmed.startsWith("/") && !trimmed.startsWith("//") && !trimmed.contains('\\')) {
            val resolved = "https://$ALLOWED_HOST$trimmed"
            return if (isTrustedPortalUrl(resolved)) resolved else LOGIN_URL
        }
        return if (isTrustedPortalUrl(trimmed)) trimmed else LOGIN_URL
    }
}
