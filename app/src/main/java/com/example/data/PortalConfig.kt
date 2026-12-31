package com.example.data

import android.net.Uri
import java.util.Locale

object PortalConfig {
    const val LOGIN_URL = "https://demo5.mubkbd.top/user/login"
    const val PIN_VERIFY_URL = "https://demo5.mubkbd.top/user/pin-verify"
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
    const val MAX_BIOMETRIC_PROMPT_COUNT = 3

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

    fun isAuthOrPublicPath(rawUrl: String?): Boolean {
        if (rawUrl.isNullOrBlank()) return true
        if (!isExactPortalOrigin(rawUrl)) return true
        val path = runCatching { Uri.parse(rawUrl).path.orEmpty() }.getOrDefault("")
        return path.isBlank() ||
            path == "/" ||
            path == "/login" ||
            path == "/about" ||
            path == "/contact" ||
            path.startsWith("/user/login") ||
            path.startsWith("/user/register") ||
            path.startsWith("/user/pin-verify") ||
            path.startsWith("/user/quick-pin-login") ||
            path.startsWith("/uaer-apps") ||
            path.startsWith("/app")
    }

    fun isPinVerifyUrl(rawUrl: String?): Boolean {
        if (rawUrl.isNullOrBlank() || !isExactPortalOrigin(rawUrl)) return false
        val path = runCatching { Uri.parse(rawUrl).path.orEmpty().lowercase(Locale.US) }.getOrDefault("")
        return path.startsWith("/user/pin-verify") ||
            path.startsWith("/user/quick-pin-login")
    }

    fun isAuthenticatedPortalPath(rawUrl: String?): Boolean {
        if (rawUrl.isNullOrBlank() || !isExactPortalOrigin(rawUrl)) return false
        val path = runCatching { Uri.parse(rawUrl).path.orEmpty() }.getOrDefault("")
        return path.startsWith("/user/") && !isAuthOrPublicPath(rawUrl)
    }

    fun isPaymentGatewayUrl(rawUrl: String?): Boolean {
        if (rawUrl.isNullOrBlank()) return false
        val uri = runCatching { Uri.parse(rawUrl.trim()) }.getOrNull() ?: return false
        val host = uri.host?.lowercase(Locale.US).orEmpty()
        val path = uri.path?.lowercase(Locale.US).orEmpty()
        val query = uri.query?.lowercase(Locale.US).orEmpty()

        val paymentHostTokens = listOf(
            "pay.", "mpay.", "payment.", "checkout.", "pgw.",
            "bka.sh", "bkash", "mynagad", "nagad", "rocket", "upay",
            "dutchbanglabank", "uddoktapay", "piprapay", "shurjopay", "shurjopayment",
            "sslcommerz", "aamarpay", "zinipay", "paystation", "portwallet", "eps.com.bd",
        )
        if (paymentHostTokens.any { host.contains(it) }) return true

        // Internal portal MFS/service pages (e.g. /user/bkash, /user/nagad, /user/rocket, /user/upay, /user/deposit)
        // share the normal Mubarak Telecom shell and persistent native header. Only treat real checkout/gateway/callback
        // flows on the portal origin as payment gateway pages.
        val isInternalUserPath = isExactPortalOrigin(rawUrl) && path.startsWith("/user/")

        val gatewayPathTokens = listOf(
            "/mpay", "/pg/", "/checkout", "/gateway", "/pgw",
            "/mubarak-pay", "/mubarakpay", "/autopay", "/auto-pay",
            "/invoice/", "/execute-payment", "/execute_payment", "/execute_pa",
            "/verify-payment", "/verify_payment", "/create-payment", "/create_payment",
            "/api/execute", "/api/payment", "/api/pay", "/callback",
            "/uddoktapay", "/piprapay", "/shurjopay", "/sslcommerz", "/aamarpay",
        )
        if (gatewayPathTokens.any { path.contains(it) }) return true

        if (!isInternalUserPath) {
            val nonUserPaymentPathTokens = listOf(
                "/payment", "/pay/", "/bkash", "/nagad", "/rocket", "/upay", "/trx", "/deposit",
            )
            if (nonUserPaymentPathTokens.any { path.contains(it) } || path == "/pay") return true
        }

        return query.contains("paymentid=") || query.contains("payment_id=") ||
            query.contains("invoice_id=") || query.contains("checkout") ||
            query.contains("trxid=") || (query.contains("token=") && path.contains("pay"))
    }

    /**
     * Allows HTTPS payment gateway checkouts to stay 100% inside the in-app WebView
     * while keeping window.MubkApp strictly disabled on them.
     */
    fun isAllowedInAppPaymentUrl(rawUrl: String?): Boolean {
        if (rawUrl.isNullOrBlank()) return false
        val uri = runCatching { Uri.parse(rawUrl.trim()) }.getOrNull() ?: return false
        val scheme = uri.scheme?.lowercase(Locale.US) ?: return false
        if (scheme != "https") return false
        return isTrustedPortalUrl(rawUrl) || isPaymentGatewayUrl(rawUrl)
    }

    /**
     * Strict whitelist: ONLY inject dashboard-specific CSS/modal overrides on the exact
     * dashboard home page so payment gateways, checkouts, and all inner forms stay 100% native.
     */
    fun isDashboardUiInjectionAllowed(rawUrl: String?): Boolean {
        if (rawUrl.isNullOrBlank()) return false
        if (!isExactPortalOrigin(rawUrl)) return false
        if (isPaymentGatewayUrl(rawUrl)) return false
        val path = runCatching {
            Uri.parse(rawUrl).path.orEmpty().trimEnd('/').lowercase(Locale.US)
        }.getOrDefault("")
        return path == "/user" || path == "/user/dashboard" || path == "/user/home"
    }
}
