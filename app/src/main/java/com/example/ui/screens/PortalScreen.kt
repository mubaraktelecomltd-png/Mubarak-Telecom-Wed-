package com.example.ui.screens

import android.annotation.SuppressLint
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.Color
import android.net.Uri
import android.os.Build
import android.util.Log
import android.view.HapticFeedbackConstants
import android.view.View
import android.view.ViewGroup
import android.view.inputmethod.InputMethodManager
import android.webkit.CookieManager
import android.webkit.JavascriptInterface
import android.webkit.RenderProcessGoneDetail
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.runtime.key
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color as ComposeColor
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalInspectionMode
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import coil.compose.AsyncImage
import com.example.R
import com.example.data.PortalConfig
import com.example.data.PortalUiState
import org.json.JSONObject

class MubkJsBridge(
    private val packageName: String,
    private val deviceId: String,
    private val deviceName: String,
    private val appVersion: String,
    private val onRequestBiometricAuth: (callbackName: String) -> Unit = {},
    private val onSetBiometricLockEnabled: (enabled: Boolean) -> Unit = {},
    private val onHapticFeedback: () -> Unit = {},
    @Volatile var tokenSnapshot: String = "",
    @Volatile var isAllowedOrigin: Boolean = false,
    @Volatile var hasNotificationPermission: Boolean = false,
    @Volatile var isBiometricSupported: Boolean = false,
    @Volatile var isBiometricLockEnabledFlag: Boolean = false,
) {
    internal fun userAgentVersion(): String = appVersion.ifBlank { "1.0" }

    @JavascriptInterface
    fun hapticTap() {
        if (!isAllowedOrigin) return
        onHapticFeedback()
    }

    @JavascriptInterface
    fun getFcmToken(): String = if (isAllowedOrigin) tokenSnapshot else ""

    @JavascriptInterface
    fun getPackageName(): String = if (isAllowedOrigin) packageName else ""

    @JavascriptInterface
    fun getPlatform(): String = if (isAllowedOrigin) "android" else ""

    @JavascriptInterface
    fun getDeviceId(): String = if (isAllowedOrigin) deviceId else ""

    @JavascriptInterface
    fun getDeviceName(): String = if (isAllowedOrigin) deviceName else ""

    @JavascriptInterface
    fun getAppVersion(): String = if (isAllowedOrigin) appVersion else ""

    @JavascriptInterface
    fun isNativeApp(): Boolean = isAllowedOrigin

    @JavascriptInterface
    fun isBiometricAvailable(): Boolean = isAllowedOrigin && isBiometricSupported

    @JavascriptInterface
    fun isBiometricLockEnabled(): Boolean = isAllowedOrigin && isBiometricLockEnabledFlag

    @JavascriptInterface
    fun setBiometricLockEnabled(enabled: Boolean) {
        if (!isAllowedOrigin) return
        onSetBiometricLockEnabled(enabled)
    }

    @JavascriptInterface
    fun requestBiometricAuth(callbackName: String) {
        if (!isAllowedOrigin) return
        if (!SAFE_JS_CALLBACK.matches(callbackName)) return
        onRequestBiometricAuth(callbackName)
    }

    @JavascriptInterface
    fun getDevicePayloadJson(): String {
        if (!isAllowedOrigin) return "{}"
        return buildPayloadJsonString()
    }

    @JavascriptInterface
    fun reportSyncResult(ok: Boolean, statusCode: Int, endpoint: String, detail: String) {
        if (!isAllowedOrigin) return
        val safeDetail = detail.take(120)
        if (ok) {
            Log.i("FcmSync", "Synced via $endpoint (HTTP $statusCode): $safeDetail")
        } else {
            Log.w("FcmSync", "Sync failed via $endpoint (HTTP $statusCode): $safeDetail")
        }
    }

    fun buildPayloadJsonString(): String {
        return JSONObject().apply {
            put("fcm_token", tokenSnapshot)
            put("platform", "android")
            put("device_id", deviceId)
            put("device_name", deviceName)
            put("app_version", appVersion)
        }.toString()
    }

    companion object {
        private val SAFE_JS_CALLBACK = Regex("^[A-Za-z_][A-Za-z0-9_]{0,63}$")
    }
}

private fun hideSoftKeyboard(view: View?) {
    if (view == null) return
    runCatching {
        val imm = view.context.getSystemService(Context.INPUT_METHOD_SERVICE) as? InputMethodManager
        imm?.hideSoftInputFromWindow(view.windowToken, 0)
        view.clearFocus()
    }
}

fun injectWebViewCompatibilityFixes(
    webView: WebView,
    jsBridge: MubkJsBridge,
    currentUrl: String? = null,
) {
    val targetUrl = currentUrl ?: webView.url
    val isPaymentPage = PortalConfig.isPaymentGatewayUrl(targetUrl)
    val allowDashboardOverrides = jsBridge.isAllowedOrigin &&
        PortalConfig.isDashboardUiInjectionAllowed(targetUrl)

    if (!allowDashboardOverrides) {
        if (isPaymentPage) {
            // Safe, minimal payment-page layout guard:
            // - Removes any leftover dashboard CSS
            // - Adds mobile viewport meta ONLY if missing (fixes desktop-width bKash/PGW pages)
            // - Prevents html/body/iframe height collapse and top/bottom modal clipping
            // - Never alters gateway colors, borders, inputs, buttons, or JS logic
            val paymentSafeScript = """
                (function() {
                    try {
                        var oldStyle = document.getElementById('mubk-webview-compat-style');
                        if (oldStyle && oldStyle.parentNode) oldStyle.parentNode.removeChild(oldStyle);

                        var head = document.head || document.getElementsByTagName('head')[0];
                        if (head) {
                            var vp = document.querySelector('meta[name="viewport"]');
                            if (!vp) {
                                vp = document.createElement('meta');
                                vp.name = 'viewport';
                                vp.content = 'width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes';
                                head.appendChild(vp);
                            }
                            if (!document.getElementById('mubk-payment-safe-style')) {
                                var pStyle = document.createElement('style');
                                pStyle.id = 'mubk-payment-safe-style';
                                pStyle.textContent =
                                    'html, body {' +
                                        'width: 100% !important;' +
                                        'min-height: 100vh !important;' +
                                        'min-height: 100dvh !important;' +
                                        'height: auto !important;' +
                                        'margin: 0 !important;' +
                                        'overflow-y: auto !important;' +
                                        'overflow-x: auto !important;' +
                                        '-webkit-overflow-scrolling: touch !important;' +
                                    '}' +
                                    'input, textarea, select, [contenteditable="true"] {' +
                                        '-webkit-user-select: text !important;' +
                                        'user-select: text !important;' +
                                    '}';
                                head.appendChild(pStyle);
                            }
                        }

                        var vh = Math.max(window.innerHeight || 0, document.documentElement ? document.documentElement.clientHeight : 0);

                        // 1. Expand any vertically collapsed payment iframe (e.g., default 150px iframe height)
                        var iframes = document.querySelectorAll('iframe');
                        for (var i = 0; i < iframes.length; i++) {
                            var fr = iframes[i];
                            var fRect = fr.getBoundingClientRect();
                            var src = (fr.getAttribute('src') || '').toLowerCase();
                            var looksLikePayment = (
                                iframes.length === 1 ||
                                src.indexOf('bka') !== -1 ||
                                src.indexOf('pay') !== -1 ||
                                src.indexOf('nagad') !== -1 ||
                                src.indexOf('rocket') !== -1 ||
                                src.indexOf('checkout') !== -1 ||
                                src.indexOf('invoice') !== -1
                            );
                            if (looksLikePayment && fRect.width > 120 && fRect.height > 0 && fRect.height < 420) {
                                fr.style.setProperty('width', '100%', 'important');
                                fr.style.setProperty('min-height', (vh > 320 ? vh + 'px' : '100vh'), 'important');
                                fr.style.setProperty('height', (vh > 320 ? vh + 'px' : '100vh'), 'important');
                                fr.style.setProperty('max-height', 'none', 'important');
                                fr.style.setProperty('display', 'block', 'important');
                                fr.style.setProperty('border', '0', 'important');
                            }
                        }

                        // 2. Un-clip any collapsed overflow:hidden wrapper slicing a payment dialog
                        var candidates = document.querySelectorAll('div, section, main, form');
                        for (var j = 0; j < candidates.length; j++) {
                            var el = candidates[j];
                            if (el.children.length === 0) continue;
                            var cs = window.getComputedStyle(el);
                            if (!cs) continue;
                            var r = el.getBoundingClientRect();
                            if ((cs.overflow === 'hidden' || cs.overflowY === 'hidden') &&
                                r.height > 0 && r.height < 280 &&
                                el.scrollHeight > r.height + 24 &&
                                r.width > (window.innerWidth || 300) * 0.6) {
                                el.style.setProperty('overflow', 'visible', 'important');
                                el.style.setProperty('overflow-y', 'auto', 'important');
                                el.style.setProperty('height', 'auto', 'important');
                                el.style.setProperty('max-height', 'none', 'important');
                            }
                        }

                        // 3. Rescue any fixed/absolute payment modal pushed above the top of the screen
                        var overlays = document.querySelectorAll('div, section, main, form');
                        for (var k = 0; k < overlays.length; k++) {
                            var box = overlays[k];
                            var bcs = window.getComputedStyle(box);
                            if (!bcs) continue;
                            if (bcs.position !== 'fixed' && bcs.position !== 'absolute') continue;
                            var br = box.getBoundingClientRect();
                            if (br.width < 180 || br.height < 80) continue;
                            // Skip full-viewport backdrops themselves
                            if (br.top >= -4 && br.bottom >= vh - 8 && br.width >= (window.innerWidth || 300) * 0.9) {
                                continue;
                            }
                            if (br.top < -8 && vh > 320) {
                                box.style.setProperty('top', '16px', 'important');
                                box.style.setProperty('bottom', 'auto', 'important');
                                box.style.setProperty('margin-top', '0', 'important');
                                box.style.setProperty('max-height', (vh - 32) + 'px', 'important');
                                box.style.setProperty('overflow-y', 'auto', 'important');
                                if (bcs.transform && bcs.transform !== 'none') {
                                    var isXCentered = bcs.left && bcs.left !== '0px' && bcs.left !== 'auto';
                                    box.style.setProperty('transform', isXCentered ? 'translateX(-50%)' : 'none', 'important');
                                }
                            }
                        }

                        // 4. Scroll cleanly to top once if no input is focused
                        var active = document.activeElement;
                        var isTyping = active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.tagName === 'SELECT');
                        if (!isTyping && (window.scrollY > 0 || (document.documentElement && document.documentElement.scrollTop > 0))) {
                            window.scrollTo(0, 0);
                        }
                    } catch (e) {}
                })();
            """.trimIndent()
            webView.post {
                runCatching { webView.evaluateJavascript(paymentSafeScript, null) }
            }
            return
        }

        // On non-dashboard, non-payment pages (login, PIN, inner forms):
        // Remove any injected stylesheets so pages stay 100% untouched.
        val cleanupScript = """
            (function() {
                try {
                    var oldStyle = document.getElementById('mubk-webview-compat-style');
                    if (oldStyle && oldStyle.parentNode) oldStyle.parentNode.removeChild(oldStyle);
                    var oldPayStyle = document.getElementById('mubk-payment-safe-style');
                    if (oldPayStyle && oldPayStyle.parentNode) oldPayStyle.parentNode.removeChild(oldPayStyle);
                } catch (e) {}
            })();
        """.trimIndent()
        webView.post {
            runCatching { webView.evaluateJavascript(cleanupScript, null) }
        }
        return
    }

    val script = """
        (function() {
            try {
                var oldPayStyle = document.getElementById('mubk-payment-safe-style');
                if (oldPayStyle && oldPayStyle.parentNode) oldPayStyle.parentNode.removeChild(oldPayStyle);

                var head = document.head || document.getElementsByTagName('head')[0];
                if (!head) return;

                if (!document.querySelector('meta[name="color-scheme"]')) {
                    var meta = document.createElement('meta');
                    meta.name = 'color-scheme';
                    meta.content = 'light only';
                    head.appendChild(meta);
                }

                // Lock viewport cleanly on dashboard pages only (never on payment gateways)
                var vp = document.querySelector('meta[name="viewport"]');
                if (vp) {
                    var vc = vp.getAttribute('content') || '';
                    if (vc.indexOf('maximum-scale=1') === -1) {
                        vp.setAttribute('content', 'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover');
                    }
                }

                if (!document.getElementById('mubk-webview-compat-style')) {
                    var style = document.createElement('style');
                    style.id = 'mubk-webview-compat-style';
                    style.textContent =
                        /* Force light rendering & crisp native font smoothing */
                        ':root, html, body {' +
                            'color-scheme: light only !important;' +
                            '-webkit-font-smoothing: antialiased !important;' +
                            '-moz-osx-font-smoothing: grayscale !important;' +
                            'text-rendering: optimizeLegibility !important;' +
                            'overscroll-behavior-y: none !important;' +
                            '-webkit-tap-highlight-color: transparent !important;' +
                            '-webkit-touch-callout: none !important;' +
                        '}' +
                        /* Hide browser scrollbars completely */
                        '::-webkit-scrollbar { width: 0 !important; height: 0 !important; display: none !important; }' +
                        'html, body { scrollbar-width: none !important; -ms-overflow-style: none !important; }' +
                        /* Native touch feel: disable accidental text selection outside form inputs */
                        'body, a, button, .card, .tile, .tile-icon, .tile-label, .user-bottom-nav, img {' +
                            '-webkit-user-select: none !important;' +
                            'user-select: none !important;' +
                            '-webkit-user-drag: none !important;' +
                        '}' +
                        'input, textarea, select, [contenteditable="true"] {' +
                            '-webkit-user-select: text !important;' +
                            'user-select: text !important;' +
                        '}' +
                        /* Zero 300ms tap delay on interactive controls */
                        'a, button, .tile, .balance-btn, .pro-notif-btn, .pro-level-btn, .user-bottom-nav a, .user-bottom-nav button {' +
                            'touch-action: manipulation !important;' +
                            '-webkit-tap-highlight-color: transparent !important;' +
                            'outline: none !important;' +
                        '}' +
                        /* Native-grade elevated dashboard cards */
                        '.card {' +
                            'border-radius: 20px !important;' +
                            'border: 1px solid rgba(15, 23, 42, 0.06) !important;' +
                            'box-shadow: 0 6px 20px -8px rgba(15, 23, 42, 0.09), 0 1px 3px rgba(15, 23, 42, 0.04) !important;' +
                            'background: #ffffff !important;' +
                        '}' +
                        /* Balanced 4-column dashboard icon grid */
                        '.grid-4 {' +
                            'display: grid !important;' +
                            'grid-template-columns: repeat(4, minmax(0, 1fr)) !important;' +
                            'gap: 14px 6px !important;' +
                        '}' +
                        /* Pro native fintech icon tiles with tactile press scale */
                        '.tile {' +
                            'display: flex !important;' +
                            'flex-direction: column !important;' +
                            'align-items: center !important;' +
                            'justify-content: flex-start !important;' +
                            'gap: 7px !important;' +
                            'padding: 8px 2px 6px !important;' +
                            'border-radius: 16px !important;' +
                            'background: transparent !important;' +
                            'box-shadow: none !important;' +
                            'transition: transform 0.14s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.14s ease !important;' +
                        '}' +
                        '.tile:hover { background: transparent !important; box-shadow: none !important; }' +
                        '.tile:active { transform: scale(0.91) !important; opacity: 0.88 !important; }' +
                        /* Uniform premium squircle icons with soft ambient glow & crisp inner highlight */
                        '.tile-icon {' +
                            'position: relative !important;' +
                            'width: 56px !important;' +
                            'height: 56px !important;' +
                            'border-radius: 17px !important;' +
                            'display: flex !important;' +
                            'align-items: center !important;' +
                            'justify-content: center !important;' +
                            'font-size: 22px !important;' +
                            'overflow: hidden !important;' +
                            'background: linear-gradient(145deg, var(--from, #2563eb) 0%, var(--to, #0a2458) 100%) !important;' +
                            'box-shadow: 0 8px 16px -6px var(--glow, rgba(30, 58, 138, 0.32)), inset 0 1px 0.5px rgba(255, 255, 255, 0.42), inset 0 -2px 4px rgba(15, 23, 42, 0.14) !important;' +
                            'transition: box-shadow 0.16s ease !important;' +
                        '}' +
                        '.tile-icon::before {' +
                            'content: "" !important;' +
                            'position: absolute !important;' +
                            'top: 0 !important; left: 0 !important; right: 0 !important;' +
                            'height: 46% !important;' +
                            'background: linear-gradient(180deg, rgba(255, 255, 255, 0.28) 0%, rgba(255, 255, 255, 0) 100%) !important;' +
                            'pointer-events: none !important;' +
                            'z-index: 1 !important;' +
                        '}' +
                        '.tile-icon i {' +
                            'position: relative !important;' +
                            'z-index: 2 !important;' +
                            'color: #ffffff !important;' +
                            'filter: drop-shadow(0 1.5px 2px rgba(15, 23, 42, 0.22)) !important;' +
                            'line-height: 1 !important;' +
                        '}' +
                        '.tile-custom-img {' +
                            'width: 100% !important;' +
                            'height: 100% !important;' +
                            'object-fit: cover !important;' +
                            'border-radius: 17px !important;' +
                            'display: block !important;' +
                            'position: relative !important;' +
                            'z-index: 2 !important;' +
                        '}' +
                        /* Crisp high-contrast native icon labels */
                        '.tile-label {' +
                            'font-size: 11px !important;' +
                            'font-weight: 600 !important;' +
                            'line-height: 1.24 !important;' +
                            'letter-spacing: -0.01em !important;' +
                            'color: #1e293b !important;' +
                            'text-align: center !important;' +
                            'display: -webkit-box !important;' +
                            '-webkit-line-clamp: 2 !important;' +
                            '-webkit-box-orient: vertical !important;' +
                            'overflow: hidden !important;' +
                            'max-width: 100% !important;' +
                        '}' +
                        '.tile-label.danger { color: #be123c !important; font-weight: 700 !important; }' +
                        '@media (max-width: 360px) {' +
                            '.grid-4 { gap: 12px 4px !important; }' +
                            '.tile-icon { width: 50px !important; height: 50px !important; border-radius: 15px !important; font-size: 20px !important; }' +
                            '.tile-custom-img { border-radius: 15px !important; }' +
                            '.tile-label { font-size: 10.2px !important; }' +
                        '}' +
                        '@media (min-width: 760px) {' +
                            '.tile-icon { width: 66px !important; height: 66px !important; border-radius: 20px !important; font-size: 26px !important; }' +
                            '.tile-custom-img { border-radius: 20px !important; }' +
                            '.tile-label { font-size: 12.5px !important; }' +
                        '}' +
                        /* Native pill style for Balance check button */
                        '.balance-btn {' +
                            'border-radius: 999px !important;' +
                            'font-weight: 700 !important;' +
                            'letter-spacing: -0.01em !important;' +
                            'box-shadow: 0 4px 12px -4px rgba(0, 71, 171, 0.25) !important;' +
                            'transition: transform 0.12s ease !important;' +
                        '}' +
                        '.balance-btn:active { transform: scale(0.95) !important; }' +
                        /* Hide server-side top loading bar & WebView giveaway tag everywhere */
                        '#appLoadingBar, .header-app-tag { display: none !important; opacity: 0 !important; height: 0 !important; width: 0 !important; pointer-events: none !important; }' +
                        /* Crisp native-grade rounded inputs & promo banner polish */
                        'input:not([type="radio"]):not([type="checkbox"]), select, textarea {' +
                            'border-radius: 12px !important;' +
                            'box-sizing: border-box !important;' +
                        '}' +
                        'input:not([type="radio"]):not([type="checkbox"]):focus, select:focus, textarea:focus {' +
                            'outline: none !important;' +
                            'border-color: #0047ab !important;' +
                            'box-shadow: 0 0 0 3px rgba(0, 71, 171, 0.14) !important;' +
                        '}' +
                        '.promo {' +
                            'border-radius: 18px !important;' +
                            'border: 1px solid rgba(15, 23, 42, 0.06) !important;' +
                            'box-shadow: 0 8px 22px -8px rgba(15, 23, 42, 0.12) !important;' +
                        '}' +
                        /* Native Material 3-inspired floating bottom navigation bar */
                        '.user-bottom-nav {' +
                            'background: #ffffff !important;' +
                            'border-top: 1px solid rgba(15, 23, 42, 0.08) !important;' +
                            'box-shadow: 0 -6px 24px -6px rgba(15, 23, 42, 0.10) !important;' +
                            'backdrop-filter: none !important;' +
                            '-webkit-backdrop-filter: none !important;' +
                        '}' +
                        '.user-bottom-nav a, .user-bottom-nav button.nav-btn-item {' +
                            'transition: transform 0.12s ease, color 0.15s ease !important;' +
                            'overflow: visible !important;' +
                            'padding: 4px 2px !important;' +
                        '}' +
                        '.user-bottom-nav a span, .user-bottom-nav button.nav-btn-item span {' +
                            'font-size: 10.5px !important;' +
                            'line-height: 1.42 !important;' +
                            'font-weight: 600 !important;' +
                            'white-space: nowrap !important;' +
                            'overflow: visible !important;' +
                            'display: block !important;' +
                            'margin-top: 2px !important;' +
                        '}' +
                        '.user-bottom-nav a:active, .user-bottom-nav button.nav-btn-item:active { transform: scale(0.92) !important; }' +
                        '.user-bottom-nav a.active i, .user-bottom-nav button.nav-btn-item.active i {' +
                            'background: #dbeafe !important;' +
                            'color: #0047ab !important;' +
                            'padding: 5px 14px !important;' +
                            'border-radius: 999px !important;' +
                        '}' +
                        /* Keep sticky app header anchored cleanly ABOVE modals with subtle native elevation */
                        '#persistentAppHeader, .app-header {' +
                            'position: fixed !important;' +
                            'top: 0 !important;' +
                            'left: 0 !important;' +
                            'right: 0 !important;' +
                            'z-index: 2147483500 !important;' +
                            'box-shadow: 0 2px 14px -4px rgba(15, 23, 42, 0.10) !important;' +
                        '}' +
                        '.pro-notif-btn, .pro-level-btn { transition: transform 0.12s ease, opacity 0.12s ease !important; }' +
                        '.pro-notif-btn:active, .pro-level-btn:active { transform: scale(0.93) !important; opacity: 0.88 !important; }' +
                        /* Bulletproof zero-blur modals positioned cleanly BELOW the app header */
                        '.notif-sheet-backdrop, .services-hub-backdrop, .pin-gate-overlay {' +
                            'backdrop-filter: none !important;' +
                            '-webkit-backdrop-filter: none !important;' +
                            'background: rgba(15, 23, 42, 0.58) !important;' +
                        '}' +
                        '.notif-sheet-backdrop, #adminNotifModal, .services-hub-backdrop, #servicesHubModal {' +
                            'position: fixed !important;' +
                            'top: var(--mubk-header-offset, 68px) !important;' +
                            'left: 0 !important;' +
                            'right: 0 !important;' +
                            'bottom: 0 !important;' +
                            'inset: var(--mubk-header-offset, 68px) 0 0 0 !important;' +
                            'width: 100% !important;' +
                            'height: auto !important;' +
                            'z-index: 2147483000 !important;' +
                        '}' +
                        '.notif-sheet-backdrop.open, #adminNotifModal.open, .services-hub-backdrop.open, #servicesHubModal.open {' +
                            'display: flex !important;' +
                            'align-items: flex-end !important;' +
                            'justify-content: center !important;' +
                            'visibility: visible !important;' +
                            'opacity: 1 !important;' +
                            'pointer-events: auto !important;' +
                        '}' +
                        '.modal-backdrop, #balanceModal.modal-backdrop, #addMoneyModal.modal-backdrop, #levelsModal.modal-backdrop {' +
                            'position: fixed !important;' +
                            'top: var(--mubk-header-offset, 68px) !important;' +
                            'left: 0 !important;' +
                            'right: 0 !important;' +
                            'bottom: 0 !important;' +
                            'inset: var(--mubk-header-offset, 68px) 0 0 0 !important;' +
                            'width: 100% !important;' +
                            'height: auto !important;' +
                            'max-height: none !important;' +
                            'z-index: 2147483000 !important;' +
                            'backdrop-filter: none !important;' +
                            '-webkit-backdrop-filter: none !important;' +
                            'background: rgba(15, 23, 42, 0.54) !important;' +
                            'overflow-y: auto !important;' +
                            '-webkit-overflow-scrolling: touch !important;' +
                            'padding: 18px 14px 48px !important;' +
                            'box-sizing: border-box !important;' +
                        '}' +
                        '.modal-backdrop.open, #balanceModal.modal-backdrop.open, #addMoneyModal.modal-backdrop.open, #levelsModal.modal-backdrop.open {' +
                            'display: block !important;' +
                            'visibility: visible !important;' +
                            'opacity: 1 !important;' +
                            'pointer-events: auto !important;' +
                        '}' +
                        '.modal-backdrop .modal-card, .modal-card, .modal-sheet {' +
                            'display: block !important;' +
                            'position: relative !important;' +
                            'width: 100% !important;' +
                            'max-width: 420px !important;' +
                            'min-width: 0 !important;' +
                            'height: auto !important;' +
                            'max-height: none !important;' +
                            'overflow: visible !important;' +
                            'margin: 0 auto 28px !important;' +
                            'padding: 24px 20px 22px !important;' +
                            'box-sizing: border-box !important;' +
                            'flex: none !important;' +
                            'animation: none !important;' +
                            'transform: none !important;' +
                            'opacity: 1 !important;' +
                            'visibility: visible !important;' +
                            'background-color: #ffffff !important;' +
                            'color: #0f172a !important;' +
                            'border-radius: 22px !important;' +
                            'box-shadow: 0 22px 52px -12px rgba(15, 23, 42, 0.36) !important;' +
                        '}' +
                        '.notif-sheet-card, .services-hub-card {' +
                            'display: flex !important;' +
                            'flex-direction: column !important;' +
                            'width: 100% !important;' +
                            'max-width: 500px !important;' +
                            'max-height: calc(100% - 14px) !important;' +
                            'overflow: hidden !important;' +
                            'animation: none !important;' +
                            'transform: none !important;' +
                            'opacity: 1 !important;' +
                            'visibility: visible !important;' +
                            'background-color: #ffffff !important;' +
                            'color: #0f172a !important;' +
                            'border-radius: 24px 24px 0 0 !important;' +
                            'box-shadow: 0 -10px 36px rgba(6, 20, 46, 0.28) !important;' +
                        '}' +
                        '.notif-list-scroll { overflow-y: auto !important; -webkit-overflow-scrolling: touch !important; flex: 1 1 auto !important; }' +
                        '.modal-title { color: #0f172a !important; display: flex !important; align-items: center !important; margin: 0 44px 16px 0 !important; }' +
                        /* Crisp Balance Check Modal matching user reference */
                        '#balanceModal .modal-card {' +
                            'width: 100% !important;' +
                            'max-width: 380px !important;' +
                            'min-height: 220px !important;' +
                            'height: auto !important;' +
                            'max-height: none !important;' +
                            'overflow: visible !important;' +
                            'border-radius: 20px !important;' +
                            'padding: 26px 22px 24px !important;' +
                            'border: 2px solid #bfdbfe !important;' +
                            'box-shadow: 0 22px 48px -12px rgba(15, 23, 42, 0.34) !important;' +
                            'position: relative !important;' +
                        '}' +
                        '#balanceModal .modal-card::before { display: none !important; content: none !important; }' +
                        '#balanceModal .modal-title {' +
                            'color: #1d4ed8 !important;' +
                            'font-size: 18px !important;' +
                            'font-weight: 800 !important;' +
                            'letter-spacing: -0.02em !important;' +
                            'margin: 0 44px 20px 0 !important;' +
                            'text-align: left !important;' +
                            'display: block !important;' +
                        '}' +
                        '#balanceModal .modal-close {' +
                            'position: absolute !important;' +
                            'top: 14px !important;' +
                            'right: 14px !important;' +
                            'width: 40px !important;' +
                            'height: 40px !important;' +
                            'border-radius: 50% !important;' +
                            'border: 1.5px solid #cbd5e1 !important;' +
                            'background: #f8fafc !important;' +
                            'color: #475569 !important;' +
                            'font-size: 24px !important;' +
                            'line-height: 1 !important;' +
                            'display: flex !important;' +
                            'align-items: center !important;' +
                            'justify-content: center !important;' +
                            'cursor: pointer !important;' +
                        '}' +
                        '#balanceModal .radio-row {' +
                            'display: flex !important;' +
                            'flex-direction: row !important;' +
                            'align-items: center !important;' +
                            'justify-content: space-between !important;' +
                            'gap: 10px !important;' +
                            'margin: 8px 0 20px !important;' +
                        '}' +
                        '#balanceModal .radio-opt {' +
                            'display: inline-flex !important;' +
                            'align-items: center !important;' +
                            'gap: 7px !important;' +
                            'font-size: 14.5px !important;' +
                            'font-weight: 700 !important;' +
                            'color: #1e293b !important;' +
                            'background: transparent !important;' +
                            'border: 0 !important;' +
                            'padding: 8px 4px !important;' +
                            'min-height: 40px !important;' +
                        '}' +
                        '#balanceModal .radio-opt input[type="radio"] {' +
                            'width: 20px !important;' +
                            'height: 20px !important;' +
                            'min-width: 20px !important;' +
                            'min-height: 20px !important;' +
                            'accent-color: #e11d48 !important;' +
                            'margin: 0 !important;' +
                        '}' +
                        '#balanceModal .result-box {' +
                            'margin: 0 0 16px !important;' +
                            'border-radius: 12px !important;' +
                            'font-weight: 700 !important;' +
                        '}' +
                        '#balanceModal .btn-primary {' +
                            'width: 100% !important;' +
                            'height: 48px !important;' +
                            'min-height: 48px !important;' +
                            'margin: 0 !important;' +
                            'border: 0 !important;' +
                            'border-radius: 12px !important;' +
                            'background: linear-gradient(135deg, #1d4ed8 0%, #0047ab 100%) !important;' +
                            'color: #ffffff !important;' +
                            'font-size: 15px !important;' +
                            'font-weight: 800 !important;' +
                            'letter-spacing: 0.04em !important;' +
                            'text-transform: uppercase !important;' +
                            'box-shadow: 0 8px 18px -6px rgba(29, 78, 216, 0.5) !important;' +
                            'display: flex !important;' +
                            'align-items: center !important;' +
                            'justify-content: center !important;' +
                        '}' +
                        '#balanceModal .btn-primary:active { transform: scale(0.97) !important; }' +
                        '#addMoneyModal .modal-card { min-height: 360px !important; }' +
                        '#levelsModal .modal-card { min-height: 300px !important; }';
                    head.appendChild(style);
                }

                // Measure actual persistent header height so modals ALWAYS sit cleanly below it
                function getHeaderOffsetPx() {
                    var hdr = document.getElementById('persistentAppHeader') || document.querySelector('.app-header, header');
                    if (!hdr) return 0;
                    var rect = hdr.getBoundingClientRect();
                    if (!rect || rect.height < 24) return 0;
                    return Math.ceil(rect.height);
                }

                function syncHeaderOffsetVar() {
                    var px = getHeaderOffsetPx();
                    if (document.documentElement) {
                        document.documentElement.style.setProperty('--mubk-header-offset', px + 'px');
                    }
                    return px;
                }
                syncHeaderOffsetVar();

                // Inline style safety net whenever any modal opens (below header + zero WebView flex collapse)
                function enforceOpenModalLayout(bd) {
                    if (!bd) return;
                    var offsetPx = syncHeaderOffsetVar();
                    bd.style.setProperty('display', 'block', 'important');
                    bd.style.setProperty('position', 'fixed', 'important');
                    bd.style.setProperty('inset', offsetPx + 'px 0 0 0', 'important');
                    bd.style.setProperty('top', offsetPx + 'px', 'important');
                    bd.style.setProperty('left', '0', 'important');
                    bd.style.setProperty('right', '0', 'important');
                    bd.style.setProperty('bottom', '0', 'important');
                    bd.style.setProperty('width', '100%', 'important');
                    bd.style.setProperty('height', 'auto', 'important');
                    bd.style.setProperty('overflow-y', 'auto', 'important');
                    bd.style.setProperty('padding', '18px 14px 48px', 'important');
                    bd.style.setProperty('backdrop-filter', 'none', 'important');
                    bd.style.setProperty('-webkit-backdrop-filter', 'none', 'important');
                    bd.scrollTop = 0;
                    var card = bd.querySelector('.modal-card');
                    if (card) {
                        card.style.setProperty('display', 'block', 'important');
                        card.style.setProperty('position', 'relative', 'important');
                        card.style.setProperty('width', '100%', 'important');
                        card.style.setProperty('height', 'auto', 'important');
                        card.style.setProperty('max-height', 'none', 'important');
                        card.style.setProperty('overflow', 'visible', 'important');
                        card.style.setProperty('flex', 'none', 'important');
                        card.style.setProperty('transform', 'none', 'important');
                        card.style.setProperty('margin', '0 auto 28px', 'important');
                    }
                }

                // Keep top offset updated on orientation/resize changes without shifting over header
                if (!window.__MUBK_RESIZE_BOUND__) {
                    window.__MUBK_RESIZE_BOUND__ = true;
                    window.addEventListener('resize', function() {
                        var px = syncHeaderOffsetVar();
                        document.querySelectorAll('.modal-backdrop.open, .notif-sheet-backdrop.open, .services-hub-backdrop.open').forEach(function(bd) {
                            bd.style.setProperty('top', px + 'px', 'important');
                            bd.style.setProperty('inset', px + 'px 0 0 0', 'important');
                        });
                    }, { passive: true });
                }

                // Auto-display active login notice from notifications table ONCE per login session
                if (!window.__MUBK_AUTO_NOTIF_CHECKED__) {
                    window.__MUBK_AUTO_NOTIF_CHECKED__ = true;
                    var tryShowLoginNotice = function(attemptsLeft) {
                        try {
                            if (typeof sessionStorage !== 'undefined' && sessionStorage.getItem('mubk_login_notice_shown') === '1') {
                                return;
                            }
                            if (document.body && document.body.classList.contains('pin-locked')) {
                                if (attemptsLeft > 0) {
                                    setTimeout(function() { tryShowLoginNotice(attemptsLeft - 1); }, 800);
                                }
                                return;
                            }
                            if (document.querySelector('.modal-backdrop.open, .notif-sheet-backdrop.open, .services-hub-backdrop.open')) return;
                            if (typeof adminNoticesList === 'undefined' || !Array.isArray(adminNoticesList) || adminNoticesList.length === 0) return;
                            if (typeof openNotifModal !== 'function') return;

                            var readIds = (typeof getReadNoticeIds === 'function') ? getReadNoticeIds() : [];
                            var targetNotice = null;
                            for (var idx = 0; idx < adminNoticesList.length; idx++) {
                                var item = adminNoticesList[idx];
                                if (item && readIds.indexOf(String(item.id)) === -1) {
                                    targetNotice = item;
                                    break;
                                }
                            }
                            if (!targetNotice) {
                                targetNotice = adminNoticesList[0];
                            }

                            if (targetNotice) {
                                if (typeof sessionStorage !== 'undefined') {
                                    sessionStorage.setItem('mubk_login_notice_shown', '1');
                                }
                                openNotifModal();
                                if (typeof openNoticeDetail === 'function' && targetNotice.id !== undefined) {
                                    setTimeout(function() {
                                        try { openNoticeDetail(targetNotice.id); } catch (e) {}
                                    }, 120);
                                }
                            }
                        } catch (err) {}
                    };
                    setTimeout(function() { tryShowLoginNotice(12); }, 650);
                }

                if (!window.__MUBK_MODAL_OBSERVER__ && typeof MutationObserver !== 'undefined') {
                    window.__MUBK_MODAL_OBSERVER__ = new MutationObserver(function(mutations) {
                        mutations.forEach(function(m) {
                            var t = m.target;
                            if (!t || !t.classList || !t.classList.contains('modal-backdrop')) return;
                            if (t.classList.contains('open')) {
                                enforceOpenModalLayout(t);
                            } else {
                                t.style.removeProperty('display');
                            }
                        });
                    });
                }
                if (window.__MUBK_MODAL_OBSERVER__) {
                    document.querySelectorAll('.modal-backdrop').forEach(function(bd) {
                        if (!bd.__mubkObserved) {
                            bd.__mubkObserved = true;
                            window.__MUBK_MODAL_OBSERVER__.observe(bd, { attributes: true, attributeFilter: ['class'] });
                        }
                        if (bd.classList.contains('open')) {
                            enforceOpenModalLayout(bd);
                        } else {
                            bd.style.removeProperty('display');
                        }
                    });
                }

                // Hide broken banner images gracefully (prevents "Banner 2" broken text)
                document.querySelectorAll('.promo-slide img').forEach(function(img) {
                    if (img.complete && img.naturalWidth === 0) {
                        var slide = img.closest('.promo-slide');
                        if (slide) slide.style.display = 'none';
                    } else if (!img.__mubkErrBound) {
                        img.__mubkErrBound = true;
                        img.addEventListener('error', function() {
                            var slide = img.closest('.promo-slide');
                            if (slide) slide.style.display = 'none';
                        });
                    }
                });

                // Native subtle haptic tap feedback on dashboard icons, nav items & primary actions
                if (!window.__MUBK_HAPTICS_BOUND__) {
                    window.__MUBK_HAPTICS_BOUND__ = true;
                    document.addEventListener('pointerdown', function(ev) {
                        var el = ev.target && ev.target.closest
                            ? ev.target.closest('.tile, .balance-btn, .pro-notif-btn, .pro-level-btn, .user-bottom-nav a, .user-bottom-nav button, .btn-primary, button[type="submit"]')
                            : null;
                        if (el && window.MubkApp && typeof window.MubkApp.hapticTap === 'function') {
                            try { window.MubkApp.hapticTap(); } catch (err) {}
                        }
                    }, { passive: true });
                }
            } catch (e) {}
        })();
    """.trimIndent()
    webView.post {
        runCatching {
            webView.evaluateJavascript(script, null)
        }
    }
}

fun dispatchBiometricStatusToWebView(webView: WebView, jsBridge: MubkJsBridge) {
    if (!jsBridge.isAllowedOrigin) return
    val supported = jsBridge.isBiometricSupported
    val lockEnabled = jsBridge.isBiometricLockEnabledFlag
    val script = """
        (function() {
            window.__MUBK_BIOMETRIC_SUPPORTED__ = $supported;
            window.__MUBK_BIOMETRIC_LOCK_ENABLED__ = $lockEnabled;
            window.dispatchEvent(new CustomEvent('mubk:biometric-status', {
                detail: { supported: $supported, lockEnabled: $lockEnabled }
            }));
        })();
    """.trimIndent()
    webView.post {
        runCatching {
            webView.evaluateJavascript(script, null)
        }
    }
}

fun invokeBiometricJsCallback(webView: WebView, callbackName: String, success: Boolean, message: String = "") {
    val safeName = callbackName.takeIf { Regex("^[A-Za-z_][A-Za-z0-9_]{0,63}$").matches(it) } ?: return
    val safeMessage = JSONObject.quote(message)
    val script = """
        (function() {
            if (typeof window['$safeName'] === 'function') {
                try { window['$safeName']($success, $safeMessage); } catch (e) {}
            }
            window.dispatchEvent(new CustomEvent('mubk:biometric-result', {
                detail: { success: $success, message: $safeMessage }
            }));
        })();
    """.trimIndent()
    webView.post {
        runCatching {
            webView.evaluateJavascript(script, null)
        }
    }
}

fun dispatchFcmTokenToWebView(webView: WebView, jsBridge: MubkJsBridge) {
    if (!jsBridge.isAllowedOrigin || jsBridge.tokenSnapshot.isBlank()) return
    val payloadJson = jsBridge.buildPayloadJsonString()
    val safeToken = JSONObject.quote(jsBridge.tokenSnapshot)
    val permissionGranted = jsBridge.hasNotificationPermission
    val script = """
        (function() {
            var payload = $payloadJson;
            window.__MUBK_FCM_PAYLOAD__ = payload;
            if (typeof window.onFcmTokenReady === 'function') {
                try { window.onFcmTokenReady($safeToken, payload); } catch (e) {}
            }
            window.dispatchEvent(new CustomEvent('mubk:fcm-ready', { detail: payload }));

            // Attach fcm_token to every /logout form (static or dynamically created) so backend marks is_active = 0
            function attachLogoutToken(form) {
                if (!form || !form.querySelector) return;
                var action = (form.getAttribute('action') || '').toLowerCase();
                if (action.indexOf('/logout') === -1) return;
                var existing = form.querySelector('input[name="fcm_token"]');
                if (!existing) {
                    existing = document.createElement('input');
                    existing.type = 'hidden';
                    existing.name = 'fcm_token';
                    form.appendChild(existing);
                }
                existing.value = payload.fcm_token;
            }
            try {
                var forms = document.querySelectorAll('form[action*="/user/logout"], form[action$="/logout"]');
                forms.forEach(attachLogoutToken);
                if (!window.__MUBK_LOGOUT_LISTENER_BOUND__) {
                    window.__MUBK_LOGOUT_LISTENER_BOUND__ = true;
                    document.addEventListener('submit', function(ev) {
                        var form = ev && ev.target;
                        if (!form || !form.getAttribute) return;
                        var action = (form.getAttribute('action') || '').toLowerCase();
                        if (action.indexOf('/logout') !== -1) {
                            attachLogoutToken(form);
                            window.__MUBK_TOKEN_SYNCED__ = null;
                            try { sessionStorage.removeItem('mubk_login_notice_shown'); } catch (err) {}
                        }
                    }, true);
                }
            } catch (e) {}

            var path = window.location.pathname || '';
            var isPublicOrAuthPage =
                path === '/' ||
                path === '/login' ||
                path === '/about' ||
                path === '/contact' ||
                path.indexOf('/user/login') === 0 ||
                path.indexOf('/user/register') === 0 ||
                path.indexOf('/user/pin-verify') === 0 ||
                path.indexOf('/user/quick-pin-login') === 0 ||
                path.indexOf('/uaer-apps') === 0 ||
                path.indexOf('/app') === 0;

            // Reset per-user client notice & token flags when on auth/login pages so next user re-binds cleanly
            if (isPublicOrAuthPage) {
                window.__MUBK_TOKEN_SYNCED__ = null;
                if (path.indexOf('/user/login') === 0 || path === '/login' || path.indexOf('/user/register') === 0) {
                    try { sessionStorage.removeItem('mubk_login_notice_shown'); } catch (err) {}
                }
                return;
            }

            // Sync to MySQL fcm_tokens only after login AND notification permission is granted
            if (!$permissionGranted) {
                return;
            }

            if (!path.startsWith('/user/')) return;
            if (window.__MUBK_TOKEN_SYNCED__ === payload.fcm_token) return;
            if (window.__MUBK_TOKEN_SYNC_IN_FLIGHT__) return;

            function readCookie(name) {
                var match = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
                if (!match) return '';
                try { return decodeURIComponent(match[1]); } catch (e) { return match[1]; }
            }

            var csrfMeta = document.querySelector('meta[name="csrf-token"]');
            var csrfInput = document.querySelector('input[name="_token"]');
            var csrfToken = (csrfMeta && csrfMeta.getAttribute('content'))
                || (csrfInput && csrfInput.value)
                || '';
            var xsrfCookie = readCookie('XSRF-TOKEN');

            function report(ok, status, endpoint, detail) {
                try {
                    if (window.MubkApp && typeof window.MubkApp.reportSyncResult === 'function') {
                        window.MubkApp.reportSyncResult(!!ok, status || 0, endpoint, String(detail || ''));
                    }
                } catch (e) {}
            }

            function postToken(endpoint, allowFallback) {
                var headers = {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                };
                if (endpoint === '/user/fcm-token') {
                    if (csrfToken) {
                        headers['X-CSRF-TOKEN'] = csrfToken;
                    } else if (xsrfCookie) {
                        headers['X-XSRF-TOKEN'] = xsrfCookie;
                    }
                }

                return fetch(endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: headers,
                    body: JSON.stringify(payload)
                }).then(function(res) {
                    var status = res ? res.status : 0;
                    var ct = (res && res.headers && res.headers.get('content-type')) || '';
                    if (!res || !res.ok || ct.indexOf('application/json') === -1) {
                        report(false, status, endpoint, 'Non-JSON or error response');
                        if (allowFallback) {
                            return postToken('/api/fcm-token', false);
                        }
                        return false;
                    }
                    return res.json().then(function(data) {
                        if (data && data.status === true) {
                            window.__MUBK_TOKEN_SYNCED__ = payload.fcm_token;
                            report(true, status, endpoint, data.message || 'ok');
                            return true;
                        }
                        report(false, status, endpoint, (data && data.message) || 'status=false');
                        if (allowFallback) {
                            return postToken('/api/fcm-token', false);
                        }
                        return false;
                    }).catch(function() {
                        report(false, status, endpoint, 'JSON parse error');
                        if (allowFallback) {
                            return postToken('/api/fcm-token', false);
                        }
                        return false;
                    });
                }).catch(function(err) {
                    report(false, 0, endpoint, err && err.message ? err.message : 'network error');
                    if (allowFallback) {
                        return postToken('/api/fcm-token', false);
                    }
                    return false;
                });
            }

            window.__MUBK_TOKEN_SYNC_IN_FLIGHT__ = true;
            var primaryEndpoint = (csrfToken || xsrfCookie) ? '/user/fcm-token' : '/api/fcm-token';
            postToken(primaryEndpoint, primaryEndpoint === '/user/fcm-token').finally(function() {
                window.__MUBK_TOKEN_SYNC_IN_FLIGHT__ = false;
            });
        })();
    """.trimIndent()
    webView.post {
        runCatching {
            webView.evaluateJavascript(script, null)
        }
    }
}

@SuppressLint("SetJavaScriptEnabled")
fun createConfiguredWebView(
    webView: WebView,
    jsBridge: MubkJsBridge,
    onPageStarted: (String) -> Unit,
    onPageFinished: (String, String?, Boolean, Boolean) -> Unit,
    onProgressChanged: (Int) -> Unit,
    onPageError: (String?) -> Unit,
    onFileChooserRequested: (ValueCallback<Array<Uri>>) -> Unit,
    onOpenExternalLink: (Uri) -> Unit,
    onExternalAppMissing: () -> Unit,
    onRendererGone: (String) -> Unit,
) {
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
        webView.setRendererPriorityPolicy(WebView.RENDERER_PRIORITY_IMPORTANT, false)
    }
    webView.layoutParams = ViewGroup.LayoutParams(
        ViewGroup.LayoutParams.MATCH_PARENT,
        ViewGroup.LayoutParams.MATCH_PARENT,
    )
    webView.setBackgroundColor(Color.WHITE)
    webView.isVerticalScrollBarEnabled = false
    webView.isHorizontalScrollBarEnabled = false
    webView.overScrollMode = View.OVER_SCROLL_NEVER
    webView.isHapticFeedbackEnabled = true
    webView.setOnLongClickListener { v ->
        val wv = v as? WebView
        val currentUrl = wv?.url
        // Allow full copy/paste on payment gateways and non-dashboard pages (agent number, TrxID, etc.)
        if (!PortalConfig.isDashboardUiInjectionAllowed(currentUrl)) {
            return@setOnLongClickListener false
        }
        val hit = wv?.hitTestResult
        val type = hit?.type ?: WebView.HitTestResult.UNKNOWN_TYPE
        type != WebView.HitTestResult.EDIT_TEXT_TYPE
    }
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
        webView.isForceDarkAllowed = false
    }
    val cookieManager = CookieManager.getInstance()
    cookieManager.setAcceptCookie(true)
    cookieManager.setAcceptThirdPartyCookies(webView, true)

    webView.settings.apply {
        javaScriptEnabled = true
        javaScriptCanOpenWindowsAutomatically = true
        setSupportMultipleWindows(true)
        domStorageEnabled = true
        databaseEnabled = true
        allowFileAccess = false
        allowContentAccess = false
        mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
        useWideViewPort = true
        loadWithOverviewMode = true
        setSupportZoom(true)
        builtInZoomControls = true
        displayZoomControls = false
        textZoom = 100
        cacheMode = WebSettings.LOAD_DEFAULT
        mediaPlaybackRequiresUserGesture = false
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            isAlgorithmicDarkeningAllowed = false
        } else if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            @Suppress("DEPRECATION")
            forceDark = WebSettings.FORCE_DARK_OFF
        }
        // Strip "; wv" marker so payment gateways (bKash/Nagad/Mubarak Pay) render identically to Chrome
        userAgentString = userAgentString
            .replace("; wv", "")
            .replace(Regex("Version/\\d+\\.\\d+\\s+"), "")
    }

    webView.addJavascriptInterface(jsBridge, "MubkApp")

    webView.setDownloadListener { url, _, _, _, _ ->
        val safeUri = runCatching { Uri.parse(url) }.getOrNull() ?: return@setDownloadListener
        if (PortalConfig.isSafeExternalUrl(url)) {
            onOpenExternalLink(safeUri)
        }
    }

    webView.webChromeClient = object : WebChromeClient() {
        override fun onProgressChanged(view: WebView?, newProgress: Int) {
            onProgressChanged(newProgress)
        }

        override fun onCreateWindow(
            view: WebView?,
            isDialog: Boolean,
            isUserGesture: Boolean,
            resultMsg: android.os.Message?,
        ): Boolean {
            val hostWebView = view ?: return false
            val transport = resultMsg?.obj as? WebView.WebViewTransport ?: return false
            // Route payment gateway window.open() / target="_blank" popups inside the SAME in-app WebView
            val tempWebView = WebView(hostWebView.context)
            var handled = false
            fun redirectToHostAndDestroy(popupView: WebView?, rawUrl: String?) {
                if (handled || rawUrl.isNullOrBlank() || rawUrl == "about:blank") return
                handled = true
                if (PortalConfig.isAllowedInAppPaymentUrl(rawUrl)) {
                    hostWebView.post { hostWebView.loadUrl(rawUrl) }
                } else if (PortalConfig.isSafeExternalUrl(rawUrl)) {
                    runCatching { Uri.parse(rawUrl) }.getOrNull()?.let { onOpenExternalLink(it) }
                }
                popupView?.post {
                    runCatching {
                        popupView.stopLoading()
                        popupView.destroy()
                    }
                }
            }
            tempWebView.webViewClient = object : WebViewClient() {
                override fun shouldOverrideUrlLoading(
                    popupView: WebView?,
                    request: WebResourceRequest?,
                ): Boolean {
                    redirectToHostAndDestroy(popupView, request?.url?.toString())
                    return true
                }

                override fun onPageStarted(
                    popupView: WebView?,
                    url: String?,
                    favicon: Bitmap?,
                ) {
                    redirectToHostAndDestroy(popupView, url)
                }
            }
            transport.webView = tempWebView
            resultMsg.sendToTarget()
            return true
        }

        override fun onShowFileChooser(
            webView: WebView?,
            filePathCallback: ValueCallback<Array<Uri>>?,
            fileChooserParams: FileChooserParams?,
        ): Boolean {
            if (filePathCallback == null) return false
            onFileChooserRequested(filePathCallback)
            return true
        }
    }

    webView.webViewClient = object : WebViewClient() {
        override fun shouldOverrideUrlLoading(
            view: WebView?,
            request: WebResourceRequest?,
        ): Boolean {
            val uri = request?.url ?: return true
            val urlString = uri.toString()

            // Keep BOTH portal pages AND HTTPS payment gateway checkouts 100% inside the app
            if (PortalConfig.isAllowedInAppPaymentUrl(urlString)) {
                if (PortalConfig.isPaymentGatewayUrl(urlString)) {
                    jsBridge.isAllowedOrigin = false
                    hideSoftKeyboard(view)
                }
                return false
            }

            if (PortalConfig.isSafeExternalUrl(urlString)) {
                try {
                    val intent = Intent(Intent.ACTION_VIEW, uri)
                    view?.context?.startActivity(intent)
                } catch (_: ActivityNotFoundException) {
                    onExternalAppMissing()
                }
            }
            return true
        }

        override fun onPageStarted(view: WebView?, url: String?, favicon: Bitmap?) {
            val currentUrl = url ?: PortalConfig.LOGIN_URL
            val isPaymentPage = PortalConfig.isPaymentGatewayUrl(currentUrl)
            jsBridge.isAllowedOrigin = PortalConfig.isExactPortalOrigin(currentUrl) && !isPaymentPage
            if (isPaymentPage) {
                hideSoftKeyboard(view)
            }
            view?.settings?.apply {
                setSupportZoom(isPaymentPage || !PortalConfig.isDashboardUiInjectionAllowed(currentUrl))
            }
            onPageStarted(currentUrl)
        }

        override fun onPageCommitVisible(view: WebView?, url: String?) {
            super.onPageCommitVisible(view, url)
            val currentUrl = url ?: return
            jsBridge.isAllowedOrigin = PortalConfig.isExactPortalOrigin(currentUrl) &&
                !PortalConfig.isPaymentGatewayUrl(currentUrl)
            if (view != null) {
                injectWebViewCompatibilityFixes(view, jsBridge, currentUrl)
            }
        }

        override fun onPageFinished(view: WebView?, url: String?) {
            val currentUrl = url ?: PortalConfig.LOGIN_URL
            val isPaymentPage = PortalConfig.isPaymentGatewayUrl(currentUrl)
            jsBridge.isAllowedOrigin = PortalConfig.isExactPortalOrigin(currentUrl) && !isPaymentPage
            CookieManager.getInstance().flush()
            onPageFinished(
                currentUrl,
                view?.title,
                view?.canGoBack() == true,
                view?.canGoForward() == true,
            )
            if (view != null) {
                injectWebViewCompatibilityFixes(view, jsBridge, currentUrl)
                if (isPaymentPage) {
                    // Re-check after AJAX/JS-mounted payment dialogs (e.g. bKash checkout) finish rendering
                    view.postDelayed({
                        if (PortalConfig.isPaymentGatewayUrl(view.url)) {
                            injectWebViewCompatibilityFixes(view, jsBridge, view.url)
                        }
                    }, 350L)
                    view.postDelayed({
                        if (PortalConfig.isPaymentGatewayUrl(view.url)) {
                            injectWebViewCompatibilityFixes(view, jsBridge, view.url)
                        }
                    }, 1100L)
                } else {
                    dispatchBiometricStatusToWebView(view, jsBridge)
                    dispatchFcmTokenToWebView(view, jsBridge)
                }
            }
        }

        override fun onReceivedError(
            view: WebView?,
            request: WebResourceRequest?,
            error: WebResourceError?,
        ) {
            if (request?.isForMainFrame == true) {
                onPageError(error?.description?.toString())
            }
        }

        override fun onRenderProcessGone(
            view: WebView?,
            detail: RenderProcessGoneDetail?,
        ): Boolean {
            val crashed = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                detail?.didCrash() == true
            } else {
                true
            }
            Log.w(
                "PortalWebView",
                "WebView renderer process gone (didCrash=$crashed); recovering WebView.",
            )
            val fallbackUrl = PortalConfig.resolveTrustedUrlOrDefault(view?.url)
            onRendererGone(fallbackUrl)
            // Return true so the app stays alive instead of terminating
            return true
        }
    }
}

@Composable
fun PortalScreen(
    uiState: PortalUiState,
    webView: WebView,
    onReloadClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val isPaymentPage = PortalConfig.isPaymentGatewayUrl(uiState.currentPageUrl)

    // Ensure WebView re-computes viewport height cleanly once whenever the payment bar shows/hides
    LaunchedEffect(isPaymentPage, webView) {
        webView.post {
            webView.requestLayout()
            webView.invalidate()
        }
    }

    Box(modifier = modifier.fillMaxSize()) {
        Column(modifier = Modifier.fillMaxSize()) {
            // Instant (non-animated) payment bar avoids mid-animation WebView compositor clip bugs
            if (isPaymentPage) {
                Surface(
                    color = ComposeColor.White,
                    shadowElevation = 3.dp,
                    border = BorderStroke(0.5.dp, ComposeColor(0xFFE2E8F0)),
                    modifier = Modifier
                        .fillMaxWidth()
                        .testTag("payment_gateway_bar"),
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(52.dp)
                            .padding(horizontal = 4.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        IconButton(
                            onClick = {
                                if (webView.canGoBack()) webView.goBack()
                            },
                            modifier = Modifier.testTag("payment_back_button"),
                        ) {
                            Icon(
                                imageVector = Icons.AutoMirrored.Filled.ArrowBack,
                                contentDescription = stringResource(R.string.cd_back),
                                tint = ComposeColor(0xFF0F172A),
                            )
                        }

                        Row(
                            modifier = Modifier.weight(1f),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.Center,
                        ) {
                            Surface(
                                shape = RoundedCornerShape(999.dp),
                                color = ComposeColor(0xFFECFDF5),
                                border = BorderStroke(1.dp, ComposeColor(0xFFA7F3D0)),
                            ) {
                                Row(
                                    modifier = Modifier.padding(horizontal = 12.dp, vertical = 5.dp),
                                    verticalAlignment = Alignment.CenterVertically,
                                ) {
                                    Icon(
                                        imageVector = Icons.Filled.Lock,
                                        contentDescription = null,
                                        tint = ComposeColor(0xFF059669),
                                        modifier = Modifier.size(14.dp),
                                    )
                                    Spacer(modifier = Modifier.width(6.dp))
                                    Text(
                                        text = stringResource(R.string.payment_bar_title),
                                        style = MaterialTheme.typography.labelMedium.copy(
                                            fontWeight = FontWeight.Bold,
                                        ),
                                        color = ComposeColor(0xFF065F46),
                                    )
                                }
                            }
                        }

                        IconButton(
                            onClick = { webView.reload() },
                            modifier = Modifier.testTag("payment_reload_button"),
                        ) {
                            Icon(
                                imageVector = Icons.Filled.Refresh,
                                contentDescription = stringResource(R.string.cd_reload),
                                tint = ComposeColor(0xFF0047AB),
                            )
                        }
                    }
                }
            }

            key(webView) {
                AndroidView(
                    factory = {
                        webView.apply {
                            layoutParams = ViewGroup.LayoutParams(
                                ViewGroup.LayoutParams.MATCH_PARENT,
                                ViewGroup.LayoutParams.MATCH_PARENT,
                            )
                        }
                    },
                    modifier = Modifier
                        .weight(1f)
                        .fillMaxWidth()
                        .testTag("portal_webview"),
                )
            }
        }

        // Clean full-screen offline / server error view
        AnimatedVisibility(
            visible = uiState.hasLoadError,
            enter = fadeIn(),
            exit = fadeOut(),
        ) {
            OfflineErrorView(onRetryClick = onReloadClick)
        }
    }
}

@Composable
private fun OfflineErrorView(
    onRetryClick: () -> Unit,
) {
    val view = LocalView.current
    val previewPainter = if (LocalInspectionMode.current) {
        painterResource(R.drawable.img_offline_art)
    } else {
        null
    }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(ComposeColor(0xFFF5F8FD)),
        contentAlignment = Alignment.Center,
    ) {
        // Subtle diamond lattice matching Splash & BiometricLockScreen
        Canvas(modifier = Modifier.fillMaxSize()) {
            val w = size.width
            val h = size.height
            val tileW = w / 3.8f
            val tileH = tileW * 1.45f
            val cols = (w / tileW).toInt() + 2
            val rows = (h / tileH).toInt() + 2
            val lightShade = ComposeColor(0xFFEAF0FA).copy(alpha = 0.72f)
            val deepShade = ComposeColor(0xFFE2E8F4).copy(alpha = 0.45f)
            for (r in -1..rows) {
                for (c in -1..cols) {
                    val cx = c * tileW + if (r % 2 == 0) 0f else tileW / 2f
                    val cy = r * (tileH * 0.5f)
                    val path = Path().apply {
                        moveTo(cx, cy - tileH / 2f)
                        lineTo(cx + tileW / 2f, cy)
                        lineTo(cx, cy + tileH / 2f)
                        lineTo(cx - tileW / 2f, cy)
                        close()
                    }
                    val fillColor = if ((r + c) % 3 == 0) deepShade else lightShade
                    drawPath(path = path, color = fillColor)
                }
            }
        }

        Surface(
            modifier = Modifier
                .padding(horizontal = 24.dp)
                .widthIn(max = 400.dp)
                .fillMaxWidth(),
            shape = RoundedCornerShape(26.dp),
            color = ComposeColor.White,
            shadowElevation = 10.dp,
            border = BorderStroke(1.dp, ComposeColor(0xFFE2E8F0)),
        ) {
            Column(
                modifier = Modifier.padding(horizontal = 24.dp, vertical = 28.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Surface(
                    modifier = Modifier.size(64.dp),
                    shape = CircleShape,
                    color = ComposeColor(0xFFF1F5F9),
                    border = BorderStroke(1.dp, ComposeColor(0xFFE2E8F0)),
                ) {
                    Box(contentAlignment = Alignment.Center) {
                        AsyncImage(
                            model = R.drawable.img_mubarak_logo,
                            contentDescription = stringResource(R.string.cd_brand_logo),
                            contentScale = ContentScale.Crop,
                            modifier = Modifier
                                .fillMaxSize()
                                .clip(CircleShape),
                        )
                    }
                }

                Spacer(modifier = Modifier.height(18.dp))

                AsyncImage(
                    model = R.drawable.img_offline_art,
                    contentDescription = stringResource(R.string.cd_offline_art),
                    placeholder = previewPainter,
                    error = previewPainter,
                    contentScale = ContentScale.Crop,
                    modifier = Modifier
                        .fillMaxWidth(0.76f)
                        .aspectRatio(4f / 3f)
                        .clip(RoundedCornerShape(18.dp)),
                )

                Spacer(modifier = Modifier.height(18.dp))

                Text(
                    text = stringResource(R.string.offline_title),
                    style = MaterialTheme.typography.titleLarge.copy(
                        fontWeight = FontWeight.Bold,
                        fontSize = 20.sp,
                    ),
                    color = ComposeColor(0xFF0F172A),
                    textAlign = TextAlign.Center,
                )

                Spacer(modifier = Modifier.height(8.dp))

                Text(
                    text = stringResource(R.string.offline_subtitle),
                    style = MaterialTheme.typography.bodyMedium,
                    color = ComposeColor(0xFF475569),
                    textAlign = TextAlign.Center,
                )

                Spacer(modifier = Modifier.height(22.dp))

                Button(
                    onClick = {
                        view.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                        onRetryClick()
                    },
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(52.dp)
                        .testTag("btn_retry_portal"),
                    shape = RoundedCornerShape(14.dp),
                    colors = ButtonDefaults.buttonColors(
                        containerColor = ComposeColor(0xFF0047AB),
                        contentColor = ComposeColor.White,
                    ),
                ) {
                    Icon(
                        imageVector = Icons.Filled.Refresh,
                        contentDescription = null,
                        modifier = Modifier.size(18.dp),
                    )
                    Spacer(modifier = Modifier.size(8.dp))
                    Text(
                        text = stringResource(R.string.btn_retry),
                        fontWeight = FontWeight.SemiBold,
                        fontSize = 15.sp,
                    )
                }
            }
        }
    }
}
