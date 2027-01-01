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
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.runtime.key
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.outlined.ChatBubbleOutline
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color as ComposeColor
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalInspectionMode
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import coil.compose.AsyncImage
import coil.request.ImageRequest
import com.example.R
import com.example.data.PortalConfig
import com.example.data.PortalHeaderState
import com.example.data.PortalUiState
import com.example.util.BangladeshTime
import kotlinx.coroutines.delay
import org.json.JSONObject

class MubkJsBridge(
    private val packageName: String,
    private val deviceId: String,
    private val deviceName: String,
    private val appVersion: String,
    private val onRequestBiometricAuth: (callbackName: String) -> Unit = {},
    private val onSetBiometricLockEnabled: (enabled: Boolean) -> Unit = {},
    private val onOpenBiometricSettings: () -> Unit = {},
    private val onHapticFeedback: () -> Unit = {},
    private val onHeaderInfoSynced: (brandTitle: String, avatarUrl: String?, logoUrl: String?, unreadCount: Int) -> Unit = { _, _, _, _ -> },
    private val onHeaderAvatarCleared: () -> Unit = {},
    private val onRequestContactPicker: () -> Unit = {},
    @Volatile var tokenSnapshot: String = "",
    @Volatile var lastSyncedFcmToken: String? = null,
    @Volatile var isAllowedOrigin: Boolean = false,
    @Volatile var hasNotificationPermission: Boolean = false,
    @Volatile var isBiometricSupported: Boolean = false,
    @Volatile var hasBiometricHardwareFlag: Boolean = false,
    @Volatile var isBiometricEnrolledFlag: Boolean = false,
    @Volatile var biometricStatusCodeValue: String = "NO_HARDWARE",
    @Volatile var isBiometricLockEnabledFlag: Boolean = false,
    @Volatile var biometricPromptCountValue: Int = 0,
) {
    internal fun userAgentVersion(): String = appVersion.ifBlank { "1.0" }

    @JavascriptInterface
    fun syncHeaderInfo(brandTitle: String, avatarUrl: String, logoUrl: String, unreadCount: Int) {
        if (!isAllowedOrigin) return
        val safeBrand = brandTitle.trim().take(48)
        val safeAvatar = avatarUrl.trim().takeIf { it.startsWith("https://") && it.length <= 512 }
        val safeLogo = logoUrl.trim().takeIf { it.startsWith("https://") && it.length <= 512 }
        val safeUnread = if (unreadCount < 0) -1 else unreadCount.coerceIn(0, 999)
        onHeaderInfoSynced(safeBrand, safeAvatar, safeLogo, safeUnread)
    }

    @JavascriptInterface
    fun clearHeaderAvatar() {
        if (!isAllowedOrigin) return
        onHeaderAvatarCleared()
    }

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
    fun hasBiometricHardware(): Boolean = isAllowedOrigin && hasBiometricHardwareFlag

    @JavascriptInterface
    fun isBiometricEnrolled(): Boolean = isAllowedOrigin && isBiometricEnrolledFlag

    @JavascriptInterface
    fun getBiometricStatus(): String = if (isAllowedOrigin) biometricStatusCodeValue else "NO_HARDWARE"

    @JavascriptInterface
    fun getBiometricPromptCount(): Int = if (isAllowedOrigin) biometricPromptCountValue else 0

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
    fun openBiometricSettings() {
        if (!isAllowedOrigin) return
        onOpenBiometricSettings()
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
            lastSyncedFcmToken = tokenSnapshot
            Log.i("FcmSync", "Single token synced once via $endpoint (HTTP $statusCode): $safeDetail")
        } else {
            Log.w("FcmSync", "Sync failed via $endpoint (HTTP $statusCode): $safeDetail")
        }
    }

    @JavascriptInterface
    fun resetFcmSyncState() {
        if (!isAllowedOrigin) return
        lastSyncedFcmToken = null
    }

    @JavascriptInterface
    fun pickContact() {
        if (!isAllowedOrigin) return
        onRequestContactPicker()
    }

    @JavascriptInterface
    fun openContactPicker() {
        if (!isAllowedOrigin) return
        onRequestContactPicker()
    }

    @JavascriptInterface
    fun getTimeZone(): String = if (isAllowedOrigin) BangladeshTime.ZONE_ID else ""

    @JavascriptInterface
    fun getBangladeshUtcOffsetMinutes(): Int = if (isAllowedOrigin) BangladeshTime.UTC_OFFSET_MINUTES else 0

    @JavascriptInterface
    fun getBangladeshTimeIso(): String = if (isAllowedOrigin) BangladeshTime.formatIso() else ""

    @JavascriptInterface
    fun getBangladeshTimeDisplay(): String = if (isAllowedOrigin) BangladeshTime.formatDateTime() else ""

    fun buildPayloadJsonString(): String {
        return JSONObject().apply {
            put("fcm_token", tokenSnapshot)
            put("platform", "android")
            put("device_id", deviceId)
            put("device_name", deviceName)
            put("app_version", appVersion)
            put("timezone", BangladeshTime.ZONE_ID)
            put("utc_offset_minutes", BangladeshTime.UTC_OFFSET_MINUTES)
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
    val isAuthPortalPage = jsBridge.isAllowedOrigin &&
        PortalConfig.isAuthenticatedPortalPath(targetUrl) &&
        !isPaymentPage
    val allowDashboardOverrides = jsBridge.isAllowedOrigin &&
        PortalConfig.isDashboardUiInjectionAllowed(targetUrl)

    if (!allowDashboardOverrides) {
        if (isPaymentPage) {
            // Safe, minimal payment-page layout guard:
            // - Removes any leftover dashboard/subpage CSS
            // - Adds mobile viewport meta ONLY if missing (fixes desktop-width bKash/PGW pages)
            // - Prevents html/body/iframe height collapse and top/bottom modal clipping
            // - Never alters gateway colors, borders, inputs, buttons, or JS logic
            val paymentSafeScript = """
                (function() {
                    try {
                        var oldStyle = document.getElementById('mubk-webview-compat-style');
                        if (oldStyle && oldStyle.parentNode) oldStyle.parentNode.removeChild(oldStyle);
                        var oldSubStyle = document.getElementById('mubk-subpage-header-style');
                        if (oldSubStyle && oldSubStyle.parentNode) oldSubStyle.parentNode.removeChild(oldSubStyle);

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

        if (isAuthPortalPage) {
            // Hide subpage HTML top header cleanly so the persistent native header never changes or doubles
            val subpageHeaderScript = """
                (function() {
                    try {
                        var oldStyle = document.getElementById('mubk-webview-compat-style');
                        if (oldStyle && oldStyle.parentNode) oldStyle.parentNode.removeChild(oldStyle);
                        var oldPayStyle = document.getElementById('mubk-payment-safe-style');
                        if (oldPayStyle && oldPayStyle.parentNode) oldPayStyle.parentNode.removeChild(oldPayStyle);

                        var head = document.head || document.getElementsByTagName('head')[0];
                        if (head && !document.getElementById('mubk-subpage-header-style')) {
                            var subStyle = document.createElement('style');
                            subStyle.id = 'mubk-subpage-header-style';
                            subStyle.textContent =
                                '#sharedProHeader, .pro-topbar, #persistentAppHeader, .app-header, ' +
                                '#flxFixedHeader, .pro-header, header.pro-header, ' +
                                'body > header, header.topbar, header.navbar, .subpage-topbar, .page-topbar, .mobile-header, ' +
                                '[data-mubk-hidden-header="1"] {' +
                                    'display: none !important;' +
                                    'height: 0 !important;' +
                                    'min-height: 0 !important;' +
                                    'max-height: 0 !important;' +
                                    'padding: 0 !important;' +
                                    'margin: 0 !important;' +
                                    'border: 0 !important;' +
                                    'overflow: hidden !important;' +
                                    'visibility: hidden !important;' +
                                    'pointer-events: none !important;' +
                                '}' +
                                'body { padding-top: 10px !important; }' +
                                '.drv-alert-success, .drv-alert-info, .reg-alert-success, .reg-alert-info, ' +
                                '.rg-alert-success, .pack-alert-success, .flx-alert-success, .flexiload-alert-success, ' +
                                '.recharge-alert-success, .mfs-alert-success, .mfs-alert.success, ' +
                                '.bkash-alert-success, .nagad-alert-success, .rocket-alert-success, .upay-alert-success, ' +
                                '.am-alert-success, .add-money-alert-success, .alert-success, .alert.alert-success, ' +
                                '.alert-info, .sm-alert.success, .sm-alert.info, #serverSuccessAlert, ' +
                                '.pr-flash-success, .bottom-status-box.success, .bottom-status-box.info, ' +
                                '.flash-ok, .flash-success, .flash-info, .flash-message.success, ' +
                                '.status-alert.success, .status-banner.success, .alert-box.success, ' +
                                '.notice-success, .msg-success, .success-msg, .order-success, ' +
                                '.success-banner, .success-alert, .toast-success, .snackbar-success, ' +
                                '.notyf__toast--success, .toastify-success {' +
                                    'display: none !important;' +
                                    'height: 0 !important;' +
                                    'min-height: 0 !important;' +
                                    'max-height: 0 !important;' +
                                    'margin: 0 !important;' +
                                    'padding: 0 !important;' +
                                    'border: 0 !important;' +
                                    'overflow: hidden !important;' +
                                    'visibility: hidden !important;' +
                                    'pointer-events: none !important;' +
                                '}';
                            head.appendChild(subStyle);
                        }

                        // Hide request-submitted / success flash banners, toasts & popups on ALL portal subpages
                        // (never hides validation/PIN/balance error alerts, confirmation dialogs, or history badges)
                        function hideRequestMessages(root) {
                            try {
                                var scope = root && root.querySelectorAll ? root : document;
                                var nodes = scope.querySelectorAll('[role="status"], .toast, .pr-toast, .snackbar, .swal2-container');
                                for (var s = 0; s < nodes.length; s++) {
                                    var sEl = nodes[s];
                                    var sCls = (sEl.className && typeof sEl.className === 'string') ? sEl.className.toLowerCase() : '';
                                    var sTxt = (sEl.textContent || '').toLowerCase();
                                    if (sCls.indexOf('danger') !== -1 || sCls.indexOf('error') !== -1 || sCls.indexOf('err') !== -1 || sCls.indexOf('badge') !== -1) {
                                        continue;
                                    }
                                    if (sCls.indexOf('swal2-container') !== -1) {
                                        var isSwalSuccess = !!sEl.querySelector('.swal2-success, .swal2-icon-success');
                                        if (!isSwalSuccess) continue;
                                        sEl.style.setProperty('display', 'none', 'important');
                                        continue;
                                    }
                                    var isRequestMsg =
                                        sCls.indexOf('success') !== -1 ||
                                        sCls.indexOf('flash-ok') !== -1 ||
                                        sTxt.indexOf('has been submitted') !== -1 ||
                                        sTxt.indexOf('submitted as pending') !== -1 ||
                                        sTxt.indexOf('was deducted from your') !== -1 ||
                                        sTxt.indexOf('request submitted') !== -1 ||
                                        sTxt.indexOf('order submitted') !== -1 ||
                                        sTxt.indexOf('successfully submitted') !== -1 ||
                                        sTxt.indexOf('সফলভাবে জমা') !== -1 ||
                                        sTxt.indexOf('সফলভাবে সম্পন্ন') !== -1 ||
                                        sTxt.indexOf('রিকোয়েস্ট সফল') !== -1 ||
                                        sTxt.indexOf('রিকোয়েস্ট সফল') !== -1 ||
                                        sTxt.indexOf('অর্ডার সফল') !== -1 ||
                                        sTxt.indexOf('জমা হয়েছে') !== -1 ||
                                        sTxt.indexOf('জমা হয়েছে') !== -1 ||
                                        (sTxt.indexOf('পেন্ডিং') !== -1 && (sTxt.indexOf('trxid') !== -1 || sTxt.indexOf('ref') !== -1 || sTxt.indexOf('রিকোয়েস্ট') !== -1 || sTxt.indexOf('রিকোয়েস্ট') !== -1 || sTxt.indexOf('অর্ডার') !== -1));
                                    if (isRequestMsg) {
                                        sEl.style.setProperty('display', 'none', 'important');
                                        sEl.classList.remove('show');
                                    }
                                }
                            } catch (hideErr) {}
                        }
                        hideRequestMessages(document);
                        if (!window.__MUBK_MSG_OBSERVER__ && typeof MutationObserver !== 'undefined' && document.body) {
                            window.__MUBK_MSG_OBSERVER__ = new MutationObserver(function() {
                                hideRequestMessages(document);
                            });
                            window.__MUBK_MSG_OBSERVER__.observe(document.body, {
                                childList: true,
                                subtree: true,
                                attributes: true,
                                attributeFilter: ['class']
                            });
                        }

                        // Safe detector for custom fixed/sticky top header bars on inner Blade pages (e.g. Send Money, History)
                        var vw = window.innerWidth || (document.documentElement ? document.documentElement.clientWidth : 0);
                        var candidates = document.querySelectorAll('header, nav, div');
                        for (var i = 0; i < candidates.length; i++) {
                            var el = candidates[i];
                            if (el.getAttribute('data-mubk-hidden-header') === '1') continue;
                            var cls = (el.className && typeof el.className === 'string') ? el.className.toLowerCase() : '';
                            var idStr = (el.id || '').toLowerCase();
                            if (cls.indexOf('modal') !== -1 || cls.indexOf('backdrop') !== -1 ||
                                cls.indexOf('overlay') !== -1 || cls.indexOf('sheet') !== -1 ||
                                cls.indexOf('toast') !== -1 || cls.indexOf('bottom') !== -1 ||
                                idStr.indexOf('modal') !== -1 || idStr.indexOf('bottom') !== -1) {
                                continue;
                            }
                            if (el.tagName === 'NAV' && (cls.indexOf('bottom') !== -1 || el.getBoundingClientRect().top > 120)) {
                                continue;
                            }
                            var cs = window.getComputedStyle(el);
                            var isFixedOrSticky = cs && (cs.position === 'fixed' || cs.position === 'sticky');
                            var isTopHeaderTag = el.tagName === 'HEADER' &&
                                cls.indexOf('card') === -1 &&
                                cls.indexOf('modal') === -1 &&
                                cls.indexOf('hero') === -1 &&
                                cls.indexOf('section') === -1;
                            if (!cs || (!isFixedOrSticky && !(isTopHeaderTag && (window.scrollY || 0) < 4))) continue;
                            var r = el.getBoundingClientRect();
                            if (r.top <= 12 && r.height >= 40 && r.height <= 96 && vw > 200 && r.width >= vw * 0.85) {
                                el.setAttribute('data-mubk-hidden-header', '1');
                                el.style.setProperty('display', 'none', 'important');
                            }
                        }

                        // Reduce top padding on main wrappers that reserved space for the hidden topbar
                        var wrappers = document.querySelectorAll('body, main, .container, .page-wrap, .app-shell, .content-wrap');
                        for (var j = 0; j < wrappers.length; j++) {
                            var w = wrappers[j];
                            var wcs = window.getComputedStyle(w);
                            var pt = wcs ? parseFloat(wcs.paddingTop || '0') : 0;
                            if (pt >= 48) {
                                w.style.setProperty('padding-top', '10px', 'important');
                            }
                        }

                        // Hook Flexiload / Recharge Contact Picker button to Native Android Contact Picker
                        if (!window.__MUBK_CONTACT_HOOKED__) {
                            window.__MUBK_CONTACT_HOOKED__ = true;

                            function findNearbyPhoneInput(btn) {
                                var container = btn.closest('form, .input-group, .phone-row, .number-row, .field, .card, main, body') || document;
                                var candidate = container.querySelector('input[type="tel"], input[name="number"], input[name="phone"], input[name="mobile"], input[id*="phone" i], input[id*="number" i], input[placeholder*="01"]');
                                if (candidate) return candidate;
                                return document.querySelector('input[type="tel"], input[name="number"], input[name="phone"], input[name="mobile"], input[id*="phone" i], input[id*="number" i], input[placeholder*="01"]');
                            }

                            function looksLikeContactButton(el) {
                                if (!el) return false;
                                var tag = (el.tagName || '').toLowerCase();
                                if (tag !== 'button' && tag !== 'a' && el.getAttribute('role') !== 'button') return false;
                                var cls = (typeof el.className === 'string' ? el.className : '').toLowerCase();
                                var idStr = (el.id || '').toLowerCase();
                                var title = (el.getAttribute('title') || '').toLowerCase();
                                var aria = (el.getAttribute('aria-label') || '').toLowerCase();
                                var onclick = (el.getAttribute('onclick') || '').toLowerCase();
                                var href = (el.getAttribute('href') || '').toLowerCase();
                                var text = (el.textContent || '').trim().toLowerCase();
                                var combined = cls + ' ' + idStr + ' ' + title + ' ' + aria + ' ' + onclick + ' ' + href;

                                // Exclude support / contact-us / social / external links
                                if (href.indexOf('mailto:') === 0 || href.indexOf('tel:') === 0 ||
                                    href.indexOf('whatsapp') !== -1 || href.indexOf('t.me') !== -1 ||
                                    combined.indexOf('contact-us') !== -1 || combined.indexOf('contactus') !== -1 ||
                                    combined.indexOf('support') !== -1 || combined.indexOf('whatsapp') !== -1 ||
                                    combined.indexOf('telegram') !== -1 || combined.indexOf('help') !== -1 ||
                                    combined.indexOf('history') !== -1 || combined.indexOf('notification') !== -1) {
                                    return false;
                                }

                                if (combined.indexOf('pickcontact') !== -1 ||
                                    combined.indexOf('opencontact') !== -1 ||
                                    combined.indexOf('selectcontact') !== -1 ||
                                    combined.indexOf('phonebook') !== -1 ||
                                    combined.indexOf('address-book') !== -1 ||
                                    combined.indexOf('addressbook') !== -1 ||
                                    combined.indexOf('contact-btn') !== -1 ||
                                    combined.indexOf('contactbtn') !== -1 ||
                                    combined.indexOf('contact-picker') !== -1 ||
                                    combined.indexOf('contact_picker') !== -1 ||
                                    combined.indexOf('contact-icon') !== -1 ||
                                    combined.indexOf('btn-contact') !== -1 ||
                                    combined.indexOf('pick-contact') !== -1 ||
                                    combined.indexOf('pick_contact') !== -1 ||
                                    title.indexOf('contact') !== -1 ||
                                    aria.indexOf('contact') !== -1 ||
                                    cls.indexOf('contact') !== -1 ||
                                    idStr.indexOf('contact') !== -1) {
                                    return true;
                                }

                                // Fallback: icon-only button adjacent to a mobile number input on Flexiload page
                                var path = (window.location.pathname || '').toLowerCase();
                                if (path.indexOf('flexiload') !== -1 || path.indexOf('recharge') !== -1 || path.indexOf('topup') !== -1) {
                                    if (text === '' && el.querySelector('svg, i, img')) {
                                        var parent = el.parentElement;
                                        if (parent && parent.querySelector('input[type="tel"], input[name="number"], input[name="phone"], input[placeholder*="01"]')) {
                                            return el.getAttribute('type') !== 'submit';
                                        }
                                    }
                                }
                                return false;
                            }

                            document.addEventListener('click', function(ev) {
                                var btn = ev.target && ev.target.closest ? ev.target.closest('button, a, [role="button"]') : null;
                                if (!btn) return;
                                if (!looksLikeContactButton(btn)) return;
                                if (window.MubkApp && typeof window.MubkApp.pickContact === 'function') {
                                    ev.preventDefault();
                                    ev.stopPropagation();
                                    if (ev.stopImmediatePropagation) ev.stopImmediatePropagation();
                                    window.__MUBK_LAST_PHONE_INPUT__ = findNearbyPhoneInput(btn);
                                    try { window.MubkApp.pickContact(); } catch (err) {}
                                }
                            }, true);

                            // Intercept Web Contact Picker API if the Blade page invokes navigator.contacts.select()
                            try {
                                if (!window.__MUBK_ORIG_CONTACTS_HOOKED__) {
                                    window.__MUBK_ORIG_CONTACTS_HOOKED__ = true;
                                    var nativeContactsShim = {
                                        getProperties: function() { return Promise.resolve(['name', 'tel']); },
                                        select: function() {
                                            return new Promise(function(resolve) {
                                                window.__MUBK_CONTACT_RESOLVE__ = resolve;
                                                if (window.MubkApp && typeof window.MubkApp.pickContact === 'function') {
                                                    window.MubkApp.pickContact();
                                                } else {
                                                    resolve([]);
                                                }
                                            });
                                        }
                                    };
                                    Object.defineProperty(navigator, 'contacts', {
                                        configurable: true,
                                        get: function() { return nativeContactsShim; }
                                    });
                                }
                            } catch (shimErr) {}
                        }

                        // Ensure Flexiload page displays only the 5 standard BD operators (deduplicates any 6th/extra chip)
                        var currentPath = (window.location.pathname || '').toLowerCase();
                        if (currentPath.indexOf('flexiload') !== -1 || currentPath.indexOf('recharge') !== -1 || currentPath.indexOf('topup') !== -1) {
                            var allowedCodes = { GP: 1, RB: 1, AT: 1, BL: 1, TT: 1 };
                            var seenOps = {};
                            var opContainers = document.querySelectorAll('.op-row, .operator-row, .operators-row, .operator-list, .op-list, .operator-grid, .operator-chips, [class*="operator" i]');
                            opContainers.forEach(function(container) {
                                var chips = Array.prototype.slice.call(container.querySelectorAll('button, label, a, [role="button"]'));
                                if (chips.length < 6 || chips.length > 10) return;
                                var localSeen = {};
                                var shown = 0;
                                chips.forEach(function(chip) {
                                    var txt = (chip.textContent || '').trim().toUpperCase();
                                    var matched = null;
                                    if (/\bGP\b|GRAMEEN/.test(txt)) matched = 'GP';
                                    else if (/\bRB\b|\bROBI\b|রবি/.test(txt)) matched = 'RB';
                                    else if (/\bAT\b|AIRTEL/.test(txt)) matched = 'AT';
                                    else if (/\bBL\b|BANGLALINK/.test(txt)) matched = 'BL';
                                    else if (/\bTT\b|TELETALK|টেলিটক/.test(txt)) matched = 'TT';

                                    if (!matched || !allowedCodes[matched] || localSeen[matched] || shown >= 5) {
                                        chip.style.setProperty('display', 'none', 'important');
                                    } else {
                                        localSeen[matched] = true;
                                        seenOps[matched] = true;
                                        shown++;
                                    }
                                });
                            });
                        }
                    } catch (e) {}
                })();
            """.trimIndent()
            webView.post {
                runCatching { webView.evaluateJavascript(subpageHeaderScript, null) }
            }
            return
        }

        // On non-dashboard, non-payment, non-authenticated pages (login, PIN, register):
        // Remove any injected stylesheets so pages stay 100% untouched.
        val cleanupScript = """
            (function() {
                try {
                    var oldStyle = document.getElementById('mubk-webview-compat-style');
                    if (oldStyle && oldStyle.parentNode) oldStyle.parentNode.removeChild(oldStyle);
                    var oldPayStyle = document.getElementById('mubk-payment-safe-style');
                    if (oldPayStyle && oldPayStyle.parentNode) oldPayStyle.parentNode.removeChild(oldPayStyle);
                    var oldSubStyle = document.getElementById('mubk-subpage-header-style');
                    if (oldSubStyle && oldSubStyle.parentNode) oldSubStyle.parentNode.removeChild(oldSubStyle);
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
                var oldSubStyle = document.getElementById('mubk-subpage-header-style');
                if (oldSubStyle && oldSubStyle.parentNode) oldSubStyle.parentNode.removeChild(oldSubStyle);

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
                        /* Hide web request-confirmation flash banners inside the app across dashboard & all portal services */
                        '.drv-alert-success, .drv-alert-info, .reg-alert-success, .reg-alert-info, ' +
                        '.rg-alert-success, .pack-alert-success, .flx-alert-success, .flexiload-alert-success, ' +
                        '.recharge-alert-success, .mfs-alert-success, .mfs-alert.success, ' +
                        '.bkash-alert-success, .nagad-alert-success, .rocket-alert-success, .upay-alert-success, ' +
                        '.am-alert-success, .add-money-alert-success, .alert-success, .alert.alert-success, ' +
                        '.alert-info, .sm-alert.success, .sm-alert.info, #serverSuccessAlert, ' +
                        '.pr-flash-success, .bottom-status-box.success, .bottom-status-box.info, ' +
                        '.flash-ok, .flash-success, .flash-info, .flash-message.success, ' +
                        '.status-alert.success, .status-banner.success, .alert-box.success, ' +
                        '.notice-success, .msg-success, .success-msg, .order-success, ' +
                        '.success-banner, .success-alert, .toast-success, .snackbar-success, ' +
                        '.notyf__toast--success, .toastify-success {' +
                            'display: none !important;' +
                            'height: 0 !important;' +
                            'min-height: 0 !important;' +
                            'max-height: 0 !important;' +
                            'margin: 0 !important;' +
                            'padding: 0 !important;' +
                            'border: 0 !important;' +
                            'overflow: hidden !important;' +
                            'visibility: hidden !important;' +
                            'pointer-events: none !important;' +
                        '}' +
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
                        /* Avoid clunky double-pill when the active nav button itself already has a dark-blue fill */
                        '.user-bottom-nav button.nav-btn-item.active {' +
                            'border-radius: 16px !important;' +
                        '}' +
                        '.user-bottom-nav button.nav-btn-item.active i {' +
                            'background: rgba(255, 255, 255, 0.22) !important;' +
                            'color: #ffffff !important;' +
                            'padding: 4px 12px !important;' +
                        '}' +
                        /* Hide HTML dashboard header because persistent native header sits cleanly above WebView */
                        '#persistentAppHeader, .app-header {' +
                            'display: none !important;' +
                            'height: 0 !important;' +
                            'min-height: 0 !important;' +
                            'padding: 0 !important;' +
                            'border: 0 !important;' +
                            'overflow: hidden !important;' +
                            'visibility: hidden !important;' +
                            'pointer-events: none !important;' +
                        '}' +
                        'body { padding-top: 8px !important; }' +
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
                            'z-index: 2147483150 !important;' +
                            'box-sizing: border-box !important;' +
                        '}' +
                        '.notif-sheet-backdrop:not(.open), #adminNotifModal:not(.open), .services-hub-backdrop:not(.open), #servicesHubModal:not(.open) {' +
                            'display: none !important;' +
                            'pointer-events: none !important;' +
                        '}' +
                        '.notif-sheet-backdrop.open, #adminNotifModal.open, .services-hub-backdrop.open, #servicesHubModal.open {' +
                            'display: flex !important;' +
                            'align-items: flex-end !important;' +
                            'justify-content: center !important;' +
                            'visibility: visible !important;' +
                            'opacity: 1 !important;' +
                            'pointer-events: auto !important;' +
                            'background: rgba(15, 23, 42, 0.58) !important;' +
                            'padding: 0 !important;' +
                            'margin: 0 !important;' +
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
                        /* Solid, opaque, native fintech bottom sheets for Notifications & All Services */
                        '.notif-sheet-card, .services-hub-card, #servicesHubModal > div, .services-hub-backdrop > div {' +
                            'display: flex !important;' +
                            'flex-direction: column !important;' +
                            'position: relative !important;' +
                            'width: 100% !important;' +
                            'max-width: 520px !important;' +
                            'max-height: calc(100% - 12px) !important;' +
                            'overflow: hidden !important;' +
                            'animation: none !important;' +
                            'transform: none !important;' +
                            'opacity: 1 !important;' +
                            'visibility: visible !important;' +
                            'background: #ffffff !important;' +
                            'background-color: #ffffff !important;' +
                            'color: #0f172a !important;' +
                            'border-radius: 26px 26px 0 0 !important;' +
                            'box-shadow: 0 -14px 44px rgba(15, 23, 42, 0.30) !important;' +
                            'box-sizing: border-box !important;' +
                            'margin: 0 auto !important;' +
                        '}' +
                        '.services-hub-card .services-hub-body, #servicesHubModal .services-hub-body, .services-hub-card [class*="body"], .services-hub-card [class*="scroll"], #servicesHubModal [class*="scroll"] {' +
                            'overflow-y: auto !important;' +
                            '-webkit-overflow-scrolling: touch !important;' +
                            'flex: 1 1 auto !important;' +
                            'background: #ffffff !important;' +
                            'padding: 12px 14px 28px !important;' +
                            'box-sizing: border-box !important;' +
                        '}' +
                        '.services-hub-card [class*="section"], #servicesHubModal [class*="section"] {' +
                            'background: #f8fafc !important;' +
                            'border: 1px solid #e2e8f0 !important;' +
                            'border-radius: 18px !important;' +
                            'padding: 14px 10px !important;' +
                            'margin-bottom: 12px !important;' +
                            'box-sizing: border-box !important;' +
                        '}' +
                        '.services-hub-card .tile, #servicesHubModal .tile {' +
                            'position: static !important;' +
                            'float: none !important;' +
                            'background: transparent !important;' +
                        '}' +
                        '.services-hub-card .grid-4, #servicesHubModal .grid-4 {' +
                            'display: grid !important;' +
                            'grid-template-columns: repeat(4, minmax(0, 1fr)) !important;' +
                            'gap: 14px 6px !important;' +
                            'width: 100% !important;' +
                        '}' +
                        /* Custom flagship Login Notification Sheet matching user reference */
                        '#mubkLoginNoticeOverlay {' +
                            'position: fixed !important;' +
                            'top: var(--mubk-header-offset, 68px) !important;' +
                            'left: 0 !important; right: 0 !important; bottom: 0 !important;' +
                            'inset: var(--mubk-header-offset, 68px) 0 0 0 !important;' +
                            'z-index: 2147483400 !important;' +
                            'background: rgba(15, 23, 42, 0.56) !important;' +
                            'display: flex !important;' +
                            'align-items: flex-end !important;' +
                            'justify-content: center !important;' +
                            'padding: 0 !important;' +
                            'margin: 0 !important;' +
                            'box-sizing: border-box !important;' +
                            'animation: mubkFadeIn 0.22s ease-out !important;' +
                        '}' +
                        '@keyframes mubkFadeIn { from { opacity: 0; } to { opacity: 1; } }' +
                        '@keyframes mubkSheetUp { from { transform: translateY(32px); opacity: 0.6; } to { transform: translateY(0); opacity: 1; } }' +
                        '.mubk-notice-card {' +
                            'width: 100% !important;' +
                            'max-width: 520px !important;' +
                            'max-height: 90% !important;' +
                            'background: #ffffff !important;' +
                            'border-radius: 26px 26px 0 0 !important;' +
                            'box-shadow: 0 -16px 48px rgba(15, 23, 42, 0.30) !important;' +
                            'display: flex !important;' +
                            'flex-direction: column !important;' +
                            'overflow: hidden !important;' +
                            'box-sizing: border-box !important;' +
                            'animation: mubkSheetUp 0.28s cubic-bezier(0.22, 1, 0.36, 1) !important;' +
                        '}' +
                        '.mubk-notice-handle {' +
                            'width: 42px; height: 4px; border-radius: 999px; background: #cbd5e1; margin: 10px auto 2px; flex: 0 0 auto;' +
                        '}' +
                        '.mubk-notice-header {' +
                            'display: flex; align-items: center; gap: 12px; padding: 12px 18px 12px; flex: 0 0 auto;' +
                        '}' +
                        '.mubk-notice-bell {' +
                            'width: 42px; height: 42px; border-radius: 13px; background: #eff6ff; color: #0047ab; display: flex; align-items: center; justify-content: center; flex: 0 0 auto;' +
                        '}' +
                        '.mubk-notice-head-text { flex: 1 1 auto; min-width: 0; }' +
                        '.mubk-notice-heading { font-size: 17px; font-weight: 800; color: #0f172a; line-height: 1.25; margin: 0; }' +
                        '.mubk-notice-time { display: flex; align-items: center; gap: 5px; font-size: 12px; color: #64748b; margin-top: 3px; font-weight: 500; }' +
                        '.mubk-notice-close {' +
                            'width: 36px; height: 36px; border-radius: 50%; border: 0; background: #f1f5f9; color: #334155; font-size: 22px; line-height: 1; display: flex; align-items: center; justify-content: center; cursor: pointer; flex: 0 0 auto;' +
                        '}' +
                        '.mubk-notice-scroll { overflow-y: auto; -webkit-overflow-scrolling: touch; padding: 4px 18px 14px; flex: 1 1 auto; }' +
                        '.mubk-notice-banner { width: 100%; max-height: 220px; object-fit: cover; border-radius: 16px; display: block; margin: 0 0 14px; box-shadow: 0 6px 18px -6px rgba(15, 23, 42, 0.20); }' +
                        '.mubk-notice-box {' +
                            'background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; padding: 14px 16px; color: #1e293b; font-size: 14.5px; line-height: 1.62; word-break: break-word;' +
                        '}' +
                        '.mubk-notice-box-title { font-size: 15.5px; font-weight: 700; color: #0f172a; margin: 0 0 8px; }' +
                        '.mubk-notice-box-body { white-space: pre-line; margin: 0; }' +
                        '.mubk-notice-box a { color: #0047ab; font-weight: 600; text-decoration: underline; word-break: break-all; }' +
                        '.mubk-notice-pager { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 12px; }' +
                        '.mubk-notice-pager button { border: 1px solid #cbd5e1; background: #ffffff; color: #0f172a; border-radius: 10px; padding: 7px 14px; font-size: 12.5px; font-weight: 700; cursor: pointer; }' +
                        '.mubk-notice-pager button:disabled { opacity: 0.42; }' +
                        '.mubk-notice-pager span { font-size: 12.5px; font-weight: 700; color: #475569; }' +
                        '.mubk-notice-footer { padding: 12px 18px 18px; background: #ffffff; border-top: 1px solid #f1f5f9; flex: 0 0 auto; }' +
                        '.mubk-notice-ok {' +
                            'width: 100%; height: 48px; border: 0; border-radius: 14px; background: linear-gradient(135deg, #1d4ed8 0%, #0047ab 100%); color: #ffffff; font-size: 15px; font-weight: 700; display: flex; align-items: center; justify-content: center; gap: 8px; cursor: pointer; box-shadow: 0 8px 20px -6px rgba(0, 71, 171, 0.46);' +
                        '}' +
                        '.mubk-notice-ok:active { transform: scale(0.98); }' +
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

                // Persistent native header sits ABOVE WebView, so modal top offset inside WebView is 0px
                function getHeaderOffsetPx() {
                    return 0;
                }

                function syncHeaderOffsetVar() {
                    if (document.documentElement) {
                        document.documentElement.style.setProperty('--mubk-header-offset', '0px');
                    }
                    return 0;
                }
                syncHeaderOffsetVar();

                // Re-trigger global live header sync helper when dashboard DOM settles
                if (typeof window.__mubkPushHeaderInfo === 'function') {
                    window.__mubkPushHeaderInfo();
                    setTimeout(window.__mubkPushHeaderInfo, 450);
                }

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

                // Flagship Login Notification Popup Sheet (shows EVERY login from notifications table)
                function mubkEscapeHtml(str) {
                    return String(str == null ? '' : str)
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;')
                        .replace(/'/g, '&#39;');
                }
                function mubkLinkify(str) {
                    var safe = mubkEscapeHtml(str);
                    return safe.replace(/(https?:\/\/[^\s<>"']+)/gi, function(url) {
                        return '<a href="' + url + '" target="_blank" rel="noopener noreferrer">' + url + '</a>';
                    });
                }
                function mubkSafeImgUrl(url) {
                    var u = String(url || '').trim();
                    if (!u) return '';
                    if (u.indexOf('https://') === 0 || u.indexOf('http://') === 0 || (u.indexOf('/') === 0 && u.indexOf('//') !== 0)) {
                        return u;
                    }
                    return '';
                }
                function mubkOpenLoginNoticeSheet(notices) {
                    if (!Array.isArray(notices) || notices.length === 0) return;
                    var existing = document.getElementById('mubkLoginNoticeOverlay');
                    if (existing && existing.parentNode) existing.parentNode.removeChild(existing);

                    var currentIndex = 0;
                    var offsetPx = syncHeaderOffsetVar();
                    var overlay = document.createElement('div');
                    overlay.id = 'mubkLoginNoticeOverlay';
                    overlay.style.setProperty('top', offsetPx + 'px', 'important');
                    overlay.style.setProperty('inset', offsetPx + 'px 0 0 0', 'important');

                    var card = document.createElement('div');
                    card.className = 'mubk-notice-card';

                    function closeSheet() {
                        if (overlay && overlay.parentNode) overlay.parentNode.removeChild(overlay);
                    }

                    function renderNotice() {
                        var n = notices[currentIndex] || {};
                        var rawTitle = String(n.title || '').trim();
                        var rawBody = String(n.body || n.message || n.description || n.content || '').trim();
                        var rawTime = String(n.time || n.created_at_formatted || n.created_at || n.date || '').trim();
                        if (rawTime && typeof window.mubkFormatBangladeshTime === 'function') {
                            rawTime = window.mubkFormatBangladeshTime(rawTime);
                        }
                        var rawImg = mubkSafeImgUrl(n.image_url || n.image || n.banner_url || n.banner || n.photo || n.img || '');

                        var html = '';
                        html += '<div class="mubk-notice-handle"></div>';
                        html += '<div class="mubk-notice-header">';
                        html += '  <div class="mubk-notice-bell"><svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22zm6.36-6.36-.86-.86V11a5.5 5.5 0 0 0-4-5.29V5a1.5 1.5 0 0 0-3 0v.71A5.5 5.5 0 0 0 6.5 11v3.78l-.86.86A1.5 1.5 0 0 0 6.7 18h10.6a1.5 1.5 0 0 0 1.06-2.36z"/></svg></div>';
                        html += '  <div class="mubk-notice-head-text">';
                        html += '    <h3 class="mubk-notice-heading">নোটিফিকেশন</h3>';
                        if (rawTime) {
                            html += '    <div class="mubk-notice-time"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span>' + mubkEscapeHtml(rawTime) + '</span></div>';
                        }
                        html += '  </div>';
                        html += '  <button type="button" class="mubk-notice-close" id="mubkNoticeCloseBtn" aria-label="Close">&times;</button>';
                        html += '</div>';

                        html += '<div class="mubk-notice-scroll">';
                        if (rawImg) {
                            html += '  <img class="mubk-notice-banner" id="mubkNoticeBannerImg" src="' + mubkEscapeHtml(rawImg) + '" alt="" />';
                        }
                        html += '  <div class="mubk-notice-box">';
                        if (rawTitle && rawTitle !== 'নোটিফিকেশন') {
                            html += '    <div class="mubk-notice-box-title">' + mubkEscapeHtml(rawTitle) + '</div>';
                        }
                        html += '    <p class="mubk-notice-box-body">' + (rawBody ? mubkLinkify(rawBody) : mubkEscapeHtml(rawTitle)) + '</p>';
                        html += '  </div>';
                        if (notices.length > 1) {
                            html += '  <div class="mubk-notice-pager">';
                            html += '    <button type="button" id="mubkNoticePrev"' + (currentIndex === 0 ? ' disabled' : '') + '>পূর্ববর্তী</button>';
                            html += '    <span>' + (currentIndex + 1) + ' / ' + notices.length + '</span>';
                            html += '    <button type="button" id="mubkNoticeNext"' + (currentIndex >= notices.length - 1 ? ' disabled' : '') + '>পরবর্তী</button>';
                            html += '  </div>';
                        }
                        html += '</div>';

                        html += '<div class="mubk-notice-footer">';
                        html += '  <button type="button" class="mubk-notice-ok" id="mubkNoticeOkBtn"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg><span>বুঝেছি</span></button>';
                        html += '</div>';

                        card.innerHTML = html;

                        var bannerEl = card.querySelector('#mubkNoticeBannerImg');
                        if (bannerEl) {
                            bannerEl.addEventListener('error', function() { bannerEl.style.display = 'none'; });
                        }
                        var closeBtn = card.querySelector('#mubkNoticeCloseBtn');
                        if (closeBtn) closeBtn.addEventListener('click', closeSheet);
                        var okBtn = card.querySelector('#mubkNoticeOkBtn');
                        if (okBtn) okBtn.addEventListener('click', closeSheet);
                        var prevBtn = card.querySelector('#mubkNoticePrev');
                        if (prevBtn) prevBtn.addEventListener('click', function() {
                            if (currentIndex > 0) { currentIndex--; renderNotice(); }
                        });
                        var nextBtn = card.querySelector('#mubkNoticeNext');
                        if (nextBtn) nextBtn.addEventListener('click', function() {
                            if (currentIndex < notices.length - 1) { currentIndex++; renderNotice(); }
                        });
                    }

                    renderNotice();
                    overlay.appendChild(card);
                    overlay.addEventListener('click', function(ev) {
                        if (ev.target === overlay) closeSheet();
                    });
                    document.body.appendChild(overlay);
                }

                // Trigger popup EVERY time user logs into the app (resets on logout / login / cold launch)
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
                            if (document.querySelector('.modal-backdrop.open, .notif-sheet-backdrop.open, .services-hub-backdrop.open, #mubkLoginNoticeOverlay')) return;
                            if (typeof adminNoticesList === 'undefined' || !Array.isArray(adminNoticesList) || adminNoticesList.length === 0) return;

                            // Prioritize real admin/login notices ahead of personal transaction alerts
                            var loginNotices = adminNoticesList.filter(function(n) {
                                var t = String((n && n.title) || '').toLowerCase();
                                return t.indexOf('add money') === -1 && t.indexOf('রিচার্জ সফল') === -1;
                            });
                            var ordered = loginNotices.length > 0 ? loginNotices : adminNoticesList;

                            if (typeof sessionStorage !== 'undefined') {
                                sessionStorage.setItem('mubk_login_notice_shown', '1');
                            }
                            mubkOpenLoginNoticeSheet(ordered);
                        } catch (err) {}
                    };
                    setTimeout(function() { tryShowLoginNotice(12); }, 650);
                }

                // Ensure #servicesHubModal & #adminNotifModal always sit cleanly below header with opaque white sheet
                function enforceBottomSheetLayout(bd) {
                    if (!bd) return;
                    var offsetPx = syncHeaderOffsetVar();
                    if (bd.classList.contains('open')) {
                        bd.style.setProperty('display', 'flex', 'important');
                        bd.style.setProperty('align-items', 'flex-end', 'important');
                        bd.style.setProperty('justify-content', 'center', 'important');
                        bd.style.setProperty('position', 'fixed', 'important');
                        bd.style.setProperty('top', offsetPx + 'px', 'important');
                        bd.style.setProperty('inset', offsetPx + 'px 0 0 0', 'important');
                        bd.style.setProperty('background', 'rgba(15, 23, 42, 0.58)', 'important');
                        bd.style.setProperty('z-index', '2147483150', 'important');
                        var sheet = bd.querySelector('.services-hub-card, .notif-sheet-card') || bd.firstElementChild;
                        if (sheet && sheet.style) {
                            sheet.style.setProperty('display', 'flex', 'important');
                            sheet.style.setProperty('flex-direction', 'column', 'important');
                            sheet.style.setProperty('width', '100%', 'important');
                            sheet.style.setProperty('max-width', '520px', 'important');
                            sheet.style.setProperty('max-height', 'calc(100% - 12px)', 'important');
                            sheet.style.setProperty('background', '#ffffff', 'important');
                            sheet.style.setProperty('border-radius', '26px 26px 0 0', 'important');
                            sheet.style.setProperty('overflow', 'hidden', 'important');
                            sheet.style.setProperty('opacity', '1', 'important');
                            sheet.style.setProperty('visibility', 'visible', 'important');
                        }
                    } else {
                        bd.style.setProperty('display', 'none', 'important');
                    }
                }

                if (!window.__MUBK_MODAL_OBSERVER__ && typeof MutationObserver !== 'undefined') {
                    window.__MUBK_MODAL_OBSERVER__ = new MutationObserver(function(mutations) {
                        mutations.forEach(function(m) {
                            var t = m.target;
                            if (!t || !t.classList) return;
                            if (t.classList.contains('modal-backdrop')) {
                                if (t.classList.contains('open')) {
                                    enforceOpenModalLayout(t);
                                } else {
                                    t.style.removeProperty('display');
                                }
                            } else if (t.classList.contains('services-hub-backdrop') || t.classList.contains('notif-sheet-backdrop') || t.id === 'servicesHubModal' || t.id === 'adminNotifModal') {
                                enforceBottomSheetLayout(t);
                            }
                        });
                    });
                }
                // Hide dynamic request-confirmation toasts/popups on dashboard too (keep error alerts & copy toasts)
                function hideDashboardRequestMessages() {
                    try {
                        var nodes = document.querySelectorAll('[role="status"], .toast, .snackbar, .swal2-container');
                        for (var s = 0; s < nodes.length; s++) {
                            var sEl = nodes[s];
                            var sCls = (sEl.className && typeof sEl.className === 'string') ? sEl.className.toLowerCase() : '';
                            var sTxt = (sEl.textContent || '').toLowerCase();
                            if (sCls.indexOf('danger') !== -1 || sCls.indexOf('error') !== -1 || sCls.indexOf('err') !== -1 || sCls.indexOf('badge') !== -1) {
                                continue;
                            }
                            if (sCls.indexOf('swal2-container') !== -1) {
                                if (sEl.querySelector('.swal2-success, .swal2-icon-success')) {
                                    sEl.style.setProperty('display', 'none', 'important');
                                }
                                continue;
                            }
                            var isReq =
                                sCls.indexOf('success') !== -1 ||
                                sCls.indexOf('flash-ok') !== -1 ||
                                sTxt.indexOf('has been submitted') !== -1 ||
                                sTxt.indexOf('submitted as pending') !== -1 ||
                                sTxt.indexOf('was deducted from your') !== -1 ||
                                sTxt.indexOf('request submitted') !== -1 ||
                                sTxt.indexOf('order submitted') !== -1 ||
                                sTxt.indexOf('সফলভাবে জমা') !== -1 ||
                                sTxt.indexOf('সফলভাবে সম্পন্ন') !== -1 ||
                                sTxt.indexOf('রিকোয়েস্ট সফল') !== -1 ||
                                sTxt.indexOf('রিকোয়েস্ট সফল') !== -1 ||
                                sTxt.indexOf('অর্ডার সফল') !== -1;
                            if (isReq) {
                                sEl.style.setProperty('display', 'none', 'important');
                                sEl.classList.remove('show');
                            }
                        }
                    } catch (e) {}
                }
                hideDashboardRequestMessages();
                if (!window.__MUBK_MSG_OBSERVER__ && typeof MutationObserver !== 'undefined' && document.body) {
                    window.__MUBK_MSG_OBSERVER__ = new MutationObserver(hideDashboardRequestMessages);
                    window.__MUBK_MSG_OBSERVER__.observe(document.body, {
                        childList: true,
                        subtree: true,
                        attributes: true,
                        attributeFilter: ['class']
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
                    document.querySelectorAll('.services-hub-backdrop, #servicesHubModal, .notif-sheet-backdrop, #adminNotifModal').forEach(function(bd) {
                        if (!bd.__mubkObserved) {
                            bd.__mubkObserved = true;
                            window.__MUBK_MODAL_OBSERVER__.observe(bd, { attributes: true, attributeFilter: ['class'] });
                        }
                        enforceBottomSheetLayout(bd);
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
    val hasHardware = jsBridge.hasBiometricHardwareFlag
    val isEnrolled = jsBridge.isBiometricEnrolledFlag
    val statusCode = JSONObject.quote(jsBridge.biometricStatusCodeValue)
    val lockEnabled = jsBridge.isBiometricLockEnabledFlag
    val promptCount = jsBridge.biometricPromptCountValue
    val script = """
        (function() {
            window.__MUBK_BIOMETRIC_SUPPORTED__ = $supported;
            window.__MUBK_BIOMETRIC_HAS_HARDWARE__ = $hasHardware;
            window.__MUBK_BIOMETRIC_ENROLLED__ = $isEnrolled;
            window.__MUBK_BIOMETRIC_STATUS__ = $statusCode;
            window.__MUBK_BIOMETRIC_LOCK_ENABLED__ = $lockEnabled;
            window.__MUBK_BIOMETRIC_PROMPT_COUNT__ = $promptCount;
            window.dispatchEvent(new CustomEvent('mubk:biometric-status', {
                detail: {
                    supported: $supported,
                    hasHardware: $hasHardware,
                    isEnrolled: $isEnrolled,
                    status: $statusCode,
                    lockEnabled: $lockEnabled,
                    promptCount: $promptCount
                }
            }));
        })();
    """.trimIndent()
    webView.post {
        runCatching {
            webView.evaluateJavascript(script, null)
        }
    }
}

fun dispatchPinPageBiometricBridge(webView: WebView, jsBridge: MubkJsBridge) {
    if (!jsBridge.isAllowedOrigin) return
    val supported = jsBridge.isBiometricSupported
    val hasHardware = jsBridge.hasBiometricHardwareFlag
    val isEnrolled = jsBridge.isBiometricEnrolledFlag
    val script = """
        (function() {
            try {
                var path = (window.location.pathname || '').toLowerCase();
                var isPinPage = path.indexOf('/user/pin-verify') === 0 ||
                    path.indexOf('/user/quick-pin-login') === 0;
                var isLoginPage = path.indexOf('/user/login') === 0 || path === '/login';
                if (!isPinPage && !isLoginPage) return;

                var hasBio = $supported;
                var hasHw = $hasHardware;
                var enrolled = $isEnrolled;

                function readCsrf() {
                    var meta = document.querySelector('meta[name="csrf-token"]');
                    if (meta && meta.content) return meta.content;
                    var inp = document.querySelector('input[name="_token"]');
                    return (inp && inp.value) ? inp.value : '';
                }

                function getNativeCredentialId() {
                    var devId = '';
                    try {
                        if (window.MubkApp && typeof window.MubkApp.getDeviceId === 'function') {
                            devId = window.MubkApp.getDeviceId() || '';
                        }
                    } catch (e) {}
                    if (!devId) {
                        try { devId = localStorage.getItem('mt_device_id') || ''; } catch (e) {}
                    }
                    if (!devId) devId = 'android_device';
                    return 'mubk_native_' + devId;
                }

                function detectUsername() {
                    var uInp = document.querySelector('input[name="username"], input[name="phone"], input[name="email"]');
                    if (uInp && uInp.value && uInp.value.trim()) return uInp.value.trim();
                    var badge = document.querySelector('.user span, .user-chip span');
                    if (badge && badge.textContent && badge.textContent.trim()) return badge.textContent.trim();
                    return '';
                }

                function focusPinInput() {
                    var pin = document.getElementById('pinInputField') ||
                        document.querySelector('input[name="pin"]');
                    if (pin) {
                        try { pin.focus(); } catch (e) {}
                    }
                }

                function setBioStatus(msg, cls) {
                    var el = document.getElementById('bioStatus');
                    if (!el) return;
                    el.textContent = msg;
                    el.className = 'bio-note' + (cls ? ' ' + cls : '');
                }

                function setBioDisabled(disabled) {
                    var btn = document.getElementById('bioTriggerBtn');
                    if (btn) btn.disabled = !!disabled;
                }

                // Hide broken WebAuthn fingerprint controls completely on PIN-only devices (no sensor)
                if (isPinPage && !hasHw) {
                    var bBtn = document.getElementById('bioTriggerBtn');
                    var bStatus = document.getElementById('bioStatus');
                    var orDivider = document.querySelector('.or');
                    if (bBtn) bBtn.style.setProperty('display', 'none', 'important');
                    if (bStatus) bStatus.style.setProperty('display', 'none', 'important');
                    if (orDivider) orDivider.style.setProperty('display', 'none', 'important');
                    focusPinInput();
                    return;
                }

                // Update helper text on PIN page for ready / not-enrolled sensors
                if (isPinPage) {
                    if (hasBio) {
                        setBioStatus('ফিঙ্গারপ্রিন্ট অথবা PIN দিয়ে সরাসরি লগইন করুন।', '');
                    } else if (hasHw && !enrolled) {
                        setBioStatus('ফোনের Settings → Security থেকে ফিঙ্গারপ্রিন্ট যোগ করুন অথবা PIN দিন।', '');
                    }
                }

                // Callback invoked directly by Android MubkApp.requestBiometricAuth
                window.__mubkPinBioCallback = function(success, message) {
                    if (!success) {
                        setBioDisabled(false);
                        if (message === 'PIN_FALLBACK') {
                            setBioStatus('PIN লিখে লগইন করুন।', '');
                        } else if (message) {
                            setBioStatus(message, 'err');
                        } else {
                            setBioStatus('ফিঙ্গারপ্রিন্ট বাতিল হয়েছে। PIN ব্যবহার করুন।', 'err');
                        }
                        focusPinInput();
                        return;
                    }

                    setBioStatus('ফিঙ্গারপ্রিন্ট যাচাই সম্পন্ন, ড্যাশবোর্ডে নেওয়া হচ্ছে…', 'ok');
                    var credId = getNativeCredentialId();
                    var uname = detectUsername();
                    var csrf = readCsrf();
                    var payload = { credential_id: credId };
                    if (uname) payload.username = uname;

                    fetch('/user/fingerprint-login', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify(payload)
                    })
                    .then(function(res) {
                        return res.json().catch(function() { return {}; }).then(function(data) {
                            return { ok: res.ok, status: res.status, data: data };
                        });
                    })
                    .then(function(result) {
                        var d = result.data || {};
                        if (result.ok && (d.ok || d.verified)) {
                            window.location.href = d.redirect_url || '/user/dashboard';
                        } else {
                            setBioDisabled(false);
                            setBioStatus(d.message || 'লগইন সম্পন্ন হয়নি। অনুগ্রহ করে PIN ব্যবহার করুন।', 'err');
                            focusPinInput();
                        }
                    })
                    .catch(function() {
                        setBioDisabled(false);
                        setBioStatus('নেটওয়ার্ক সমস্যা হয়েছে। PIN দিয়ে চেষ্টা করুন।', 'err');
                        focusPinInput();
                    });
                };

                function startNativeFingerprint() {
                    if (!window.MubkApp || typeof window.MubkApp.requestBiometricAuth !== 'function') {
                        return false;
                    }
                    setBioDisabled(true);
                    setBioStatus('ফিঙ্গারপ্রিন্ট সেন্সরে আঙুল দিন…', '');
                    try {
                        window.MubkApp.requestBiometricAuth('__mubkPinBioCallback');
                        return true;
                    } catch (e) {
                        setBioDisabled(false);
                        return false;
                    }
                }

                // Expose auto-trigger entry point for MainActivity when landing on or resuming the PIN page
                window.__mubkTriggerPinBio = function() {
                    if (!isPinPage || !hasBio) return false;
                    return startNativeFingerprint();
                };

                // Provide compatible bridge aliases expected by pin-verify.blade.php
                window.Android = window.Android || {};
                window.Android.authenticateBiometric = function() {
                    startNativeFingerprint();
                };
                window.BiometricBridge = window.BiometricBridge || {};
                window.BiometricBridge.authenticate = function() {
                    startNativeFingerprint();
                };

                // Override click on #bioTriggerBtn in capture phase so it never falls back to broken WebAuthn
                if (!window.__MUBK_PIN_BIO_HOOKED__) {
                    window.__MUBK_PIN_BIO_HOOKED__ = true;
                    document.addEventListener('click', function(ev) {
                        var target = ev.target && ev.target.closest
                            ? ev.target.closest('#bioTriggerBtn, .bio, [data-biometric-login], button[id*="bio" i], button[id*="finger" i]')
                            : null;
                        if (!target) return;
                        if (startNativeFingerprint()) {
                            ev.preventDefault();
                            ev.stopPropagation();
                            if (ev.stopImmediatePropagation) ev.stopImmediatePropagation();
                        }
                    }, true);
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

fun triggerPinPageAutoBiometric(webView: WebView, jsBridge: MubkJsBridge) {
    if (!jsBridge.isAllowedOrigin || !jsBridge.isBiometricSupported) return
    val script = """
        (function() {
            try {
                if (typeof window.__mubkTriggerPinBio === 'function') {
                    window.__mubkTriggerPinBio();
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

fun registerNativeBiometricWithPortal(webView: WebView, jsBridge: MubkJsBridge) {
    if (!jsBridge.isAllowedOrigin) return
    val script = """
        (function() {
            try {
                var meta = document.querySelector('meta[name="csrf-token"]');
                var inp = document.querySelector('input[name="_token"]');
                var csrf = (meta && meta.content) ? meta.content : ((inp && inp.value) ? inp.value : '');
                var devId = '';
                try {
                    if (window.MubkApp && typeof window.MubkApp.getDeviceId === 'function') {
                        devId = window.MubkApp.getDeviceId() || '';
                    }
                } catch (e) {}
                if (!devId) devId = 'android_device';
                fetch('/user/biometric/register', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ credential_id: 'mubk_native_' + devId })
                }).catch(function() {});
            } catch (e) {}
        })();
    """.trimIndent()
    webView.post {
        runCatching {
            webView.evaluateJavascript(script, null)
        }
    }
}

fun dispatchLiveHeaderSync(webView: WebView, jsBridge: MubkJsBridge) {
    if (!jsBridge.isAllowedOrigin) return
    val script = """
        (function() {
            function isGenericPageWord(txt) {
                if (!txt) return true;
                var lower = txt.toLowerCase().trim();
                var blocked = [
                    'dashboard', 'home', 'login', 'sign in', 'log in', 'register',
                    'sign up', 'verify', 'security verification', 'pin verify',
                    'flexiload', 'recharge', 'send money', 'transfer', 'history',
                    'profile', 'settings', 'add balance', 'add money', 'drive pack',
                    'drive packs', 'drive offer', 'drive offers', 'drive',
                    'ড্রাইভ অফার', 'ড্রাইভ প্যাক', 'ড্রাইভ',
                    'regular pack', 'pay bill', 'notifications', 'notice', 'talikhata',
                    'demo5.mubkbd.top', 'localhost', '404', '500', 'error', 'loading',
                    'telecom server pro', 'laravel'
                ];
                return blocked.indexOf(lower) !== -1;
            }
            function resolveLiveSiteName() {
                var brandSelectors = [
                    '#persistentAppHeader .header-brand',
                    '.app-header .header-brand',
                    '#sharedProHeader .brand-text',
                    '.pro-topbar .brand-text',
                    '.pro-header .brand-text',
                    'header .brand-text',
                    '[data-site-name]',
                    '.brand-name'
                ];
                for (var i = 0; i < brandSelectors.length; i++) {
                    var el = document.querySelector(brandSelectors[i]);
                    if (el) {
                        var attrVal = (el.getAttribute('data-site-name') || '').trim();
                        var txt = (attrVal || el.textContent || '').replace(/\s+/g, ' ').trim();
                        if (txt && txt.length >= 2 && !isGenericPageWord(txt)) {
                            return txt;
                        }
                    }
                }
                var metaApp = document.querySelector('meta[name="application-name"], meta[property="og:site_name"]');
                if (metaApp && metaApp.content) {
                    var mTxt = metaApp.content.replace(/\s+/g, ' ').trim();
                    if (mTxt && mTxt.length >= 2 && !isGenericPageWord(mTxt)) {
                        return mTxt;
                    }
                }
                var logoBox = document.querySelector('.company-logo-box[title]');
                if (logoBox) {
                    var tAttr = (logoBox.getAttribute('title') || '').replace(/\s+/g, ' ').trim();
                    if (tAttr && tAttr.length >= 2 && !isGenericPageWord(tAttr)) {
                        return tAttr;
                    }
                }
                var logoAlt = document.querySelector('.company-logo-box img[alt]');
                if (logoAlt) {
                    var aAttr = (logoAlt.getAttribute('alt') || '').replace(/\s+/g, ' ').trim();
                    if (aAttr && aAttr.length >= 2 && !isGenericPageWord(aAttr)) {
                        return aAttr;
                    }
                }
                var rawTitle = (document.title || '').replace(/\s+/g, ' ').trim();
                if (rawTitle) {
                    var parts = rawTitle.split(/\s*[·|—–]\s*|\s+-\s+/);
                    for (var p = parts.length - 1; p >= 0; p--) {
                        var seg = (parts[p] || '').trim();
                        if (seg && seg.length >= 2 && !isGenericPageWord(seg)) {
                            return seg;
                        }
                    }
                }
                return '';
            }
            function resolveHttpsImageUrl(raw) {
                try {
                    var val = (raw || '').trim();
                    if (!val || val === '#' || /^data:/i.test(val) || /^blob:/i.test(val) || /^javascript:/i.test(val) || /^about:/i.test(val)) {
                        return '';
                    }
                    var resolved = new URL(val, window.location.href);
                    if (resolved.protocol === 'http:' && resolved.hostname === window.location.hostname) {
                        resolved.protocol = 'https:';
                    }
                    if (resolved.protocol !== 'https:') return '';
                    var href = resolved.href;
                    if (href.length > 512) return '';
                    if (/\/(default[-_]?avatar|no[-_]?avatar|placeholder\.(png|jpe?g|webp|svg)|blank\.(png|gif))(\?|$)/i.test(href)) {
                        return '';
                    }
                    return href;
                } catch (e) {
                    return '';
                }
            }
            function isVisibleAvatarImg(img) {
                if (!img) return false;
                if (img.hidden) return false;
                if (img.style && img.style.display === 'none') return false;
                try {
                    var cs = window.getComputedStyle(img);
                    if (cs && (cs.display === 'none' || cs.visibility === 'hidden')) return false;
                } catch (e) {}
                if (img.complete && img.naturalWidth === 0) return false;
                return true;
            }
            function resolveLiveAvatarUrl() {
                var metaAvatar = document.querySelector('meta[name="user-avatar"]');
                if (metaAvatar && metaAvatar.content) {
                    var metaUrl = resolveHttpsImageUrl(metaAvatar.content);
                    if (metaUrl) return metaUrl;
                }
                var dataAvatar = document.querySelector('[data-user-avatar]');
                if (dataAvatar) {
                    var dataUrl = resolveHttpsImageUrl(dataAvatar.getAttribute('data-user-avatar'));
                    if (dataUrl) return dataUrl;
                }
                var avatarSelectors = [
                    '#persistentAppHeader .avatar-ring img',
                    '.app-header .avatar-ring img',
                    '.pro-topbar .avatar-ring img',
                    '#avatarFrame img',
                    '.avatar-frame img',
                    '#avatarPreviewImg',
                    '.profile-avatar img',
                    '.user-avatar img'
                ];
                for (var a = 0; a < avatarSelectors.length; a++) {
                    var img = document.querySelector(avatarSelectors[a]);
                    if (!img) continue;
                    if (!img.__mubkAvatarLoadBound) {
                        img.__mubkAvatarLoadBound = true;
                        img.addEventListener('load', function() { pushHeaderInfoToNative(); });
                    }
                    if (!isVisibleAvatarImg(img)) continue;
                    var rawSrc = img.getAttribute('src') || img.currentSrc || img.src || '';
                    var safeUrl = resolveHttpsImageUrl(rawSrc);
                    if (safeUrl) return safeUrl;
                }
                return '';
            }
            function pushHeaderInfoToNative() {
                try {
                    if (!window.MubkApp || typeof window.MubkApp.syncHeaderInfo !== 'function') return;
                    var brandText = resolveLiveSiteName();
                    var avatarSrc = resolveLiveAvatarUrl();
                    var logoImg = document.querySelector('#persistentAppHeader .pro-level-btn img, .app-header .pro-level-btn img, .company-logo-box img');
                    var badgeEl = document.querySelector('#persistentAppHeader .pro-notif-badge, .app-header .pro-notif-badge');
                    var logoSrc = '';
                    if (logoImg && logoImg.getAttribute('src') && logoImg.style.display !== 'none') {
                        logoSrc = resolveHttpsImageUrl(logoImg.currentSrc || logoImg.src || logoImg.getAttribute('src') || '');
                    }
                    var unreadCount = -1;
                    if (badgeEl) {
                        unreadCount = 0;
                        if (badgeEl.style.display !== 'none') {
                            var parsed = parseInt((badgeEl.textContent || '').trim(), 10);
                            if (!isNaN(parsed) && parsed > 0) unreadCount = parsed;
                        }
                    }
                    if (brandText || avatarSrc || logoSrc || unreadCount >= 0) {
                        window.MubkApp.syncHeaderInfo(brandText, avatarSrc, logoSrc, unreadCount);
                    }
                    if (!avatarSrc && !window.__mubkAvatarApiFetched && typeof fetch === 'function') {
                        var path = (window.location.pathname || '').toLowerCase();
                        var isAuthPage = path === '/login' || path.indexOf('/user/login') === 0 || path.indexOf('/user/register') === 0 || path.indexOf('/user/pin-verify') === 0 || path.indexOf('/user/quick-pin-login') === 0;
                        if (path.indexOf('/user/') === 0 && !isAuthPage) {
                            window.__mubkAvatarApiFetched = true;
                            fetch('/user/avatar-info', {
                                method: 'GET',
                                credentials: 'same-origin',
                                cache: 'no-store',
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                            }).then(function(res) {
                                if (!res || !res.ok) return null;
                                return res.json();
                            }).then(function(data) {
                                if (!data || !data.ok) return;
                                var apiUrl = resolveHttpsImageUrl(data.avatar_url || '');
                                if (apiUrl) {
                                    window.MubkApp.syncHeaderInfo(brandText || '', apiUrl, logoSrc || '', unreadCount);
                                } else if (data.avatar_url === null && typeof window.MubkApp.clearHeaderAvatar === 'function') {
                                    window.MubkApp.clearHeaderAvatar();
                                }
                            }).catch(function() {});
                        }
                    }
                } catch (err) {}
            }
            window.__mubkPushHeaderInfo = pushHeaderInfoToNative;
            pushHeaderInfoToNative();
            setTimeout(pushHeaderInfoToNative, 450);
            setTimeout(pushHeaderInfoToNative, 1200);
            setTimeout(pushHeaderInfoToNative, 2500);
            try {
                if (typeof MutationObserver !== 'undefined') {
                    var badgeNode = document.querySelector('#persistentAppHeader .pro-notif-badge, .app-header .pro-notif-badge');
                    if (badgeNode && !badgeNode.__mubkBadgeObserved) {
                        badgeNode.__mubkBadgeObserved = true;
                        new MutationObserver(function() { pushHeaderInfoToNative(); })
                            .observe(badgeNode, { childList: true, characterData: true, attributes: true, subtree: true });
                    }
                    var brandNode = document.querySelector('#persistentAppHeader .header-brand, .app-header .header-brand, #sharedProHeader .brand-text, .pro-topbar .brand-text');
                    if (brandNode && !brandNode.__mubkBrandObserved) {
                        brandNode.__mubkBrandObserved = true;
                        new MutationObserver(function() { pushHeaderInfoToNative(); })
                            .observe(brandNode, { childList: true, characterData: true, subtree: true });
                    }
                    var avatarContainers = document.querySelectorAll('#avatarFrame, .avatar-frame, #avatarPreviewImg, #persistentAppHeader .avatar-ring, .app-header .avatar-ring, .pro-topbar .avatar-ring, .profile-avatar, .user-avatar');
                    for (var c = 0; c < avatarContainers.length; c++) {
                        var node = avatarContainers[c];
                        if (!node.__mubkAvatarObserved) {
                            node.__mubkAvatarObserved = true;
                            new MutationObserver(function() { pushHeaderInfoToNative(); })
                                .observe(node, { childList: true, subtree: true, attributes: true, attributeFilter: ['src', 'style', 'data-user-avatar', 'hidden'] });
                        }
                    }
                }
            } catch (err) {}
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

fun dispatchPickedContactToWebView(webView: WebView, number: String, name: String) {
    val safeNumber = JSONObject.quote(number)
    val safeName = JSONObject.quote(name)
    val script = """
        (function() {
            var num = $safeNumber;
            var name = $safeName;

            try {
                if (typeof window.__MUBK_CONTACT_RESOLVE__ === 'function') {
                    var resolver = window.__MUBK_CONTACT_RESOLVE__;
                    window.__MUBK_CONTACT_RESOLVE__ = null;
                    resolver([{ name: [name], tel: [num] }]);
                }
            } catch (e) {}

            try {
                if (typeof window.__onNativeContactPicked === 'function') {
                    window.__onNativeContactPicked(num, name);
                } else if (typeof window.onContactSelected === 'function') {
                    window.onContactSelected(num, name);
                }
            } catch (e) {}

            try {
                var target = window.__MUBK_LAST_PHONE_INPUT__ && document.contains(window.__MUBK_LAST_PHONE_INPUT__)
                    ? window.__MUBK_LAST_PHONE_INPUT__
                    : document.querySelector('input[type="tel"], input[name="number"], input[name="phone"], input[name="mobile"], input[id*="phone" i], input[id*="number" i], input[placeholder*="01"]');
                if (target) {
                    var setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value');
                    if (setter && setter.set) {
                        setter.set.call(target, num);
                    } else {
                        target.value = num;
                    }
                    target.dispatchEvent(new Event('input', { bubbles: true }));
                    target.dispatchEvent(new Event('change', { bubbles: true }));
                    target.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));
                    target.focus();
                }
            } catch (e) {}

            try {
                window.dispatchEvent(new CustomEvent('mubk:contact-picked', {
                    detail: { number: num, name: name }
                }));
            } catch (e) {}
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
                            try { sessionStorage.removeItem('mubk_fcm_synced_token'); } catch (err) {}
                            try { sessionStorage.removeItem('mubk_login_notice_shown'); } catch (err) {}
                            try {
                                if (window.MubkApp && typeof window.MubkApp.resetFcmSyncState === 'function') {
                                    window.MubkApp.resetFcmSyncState();
                                }
                            } catch (err) {}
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

            // Reset per-session sync flag on auth/login pages so next login binds the single token ONCE
            if (isPublicOrAuthPage) {
                window.__MUBK_TOKEN_SYNCED__ = null;
                try { sessionStorage.removeItem('mubk_fcm_synced_token'); } catch (err) {}
                try {
                    if (window.MubkApp && typeof window.MubkApp.resetFcmSyncState === 'function') {
                        window.MubkApp.resetFcmSyncState();
                    }
                } catch (err) {}
                if (path.indexOf('/user/login') === 0 || path === '/login' || path.indexOf('/user/register') === 0) {
                    try { sessionStorage.removeItem('mubk_login_notice_shown'); } catch (err) {}
                }
                return;
            }

            // Sync the single device FCM token ONCE per login session (never re-POST on icon clicks or subpages)
            if (!$permissionGranted) {
                return;
            }

            if (!path.startsWith('/user/')) return;
            var sessionSynced = '';
            try { sessionSynced = sessionStorage.getItem('mubk_fcm_synced_token') || ''; } catch (e) {}
            if (window.__MUBK_TOKEN_SYNCED__ === payload.fcm_token || sessionSynced === payload.fcm_token) return;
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
                            try { sessionStorage.setItem('mubk_fcm_synced_token', payload.fcm_token); } catch (e) {}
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

fun dispatchBangladeshTimeBridge(webView: WebView, jsBridge: MubkJsBridge) {
    if (!jsBridge.isAllowedOrigin) return
    val tz = JSONObject.quote(BangladeshTime.ZONE_ID)
    val offset = BangladeshTime.UTC_OFFSET_MINUTES
    val script = """
        (function() {
            try {
                var BD_TZ = $tz;
                var BD_OFFSET_MIN = $offset;
                window.__MUBK_TIMEZONE__ = BD_TZ;
                window.__MUBK_UTC_OFFSET_MIN__ = BD_OFFSET_MIN;

                function formatBdDate(dateObj) {
                    if (!(dateObj instanceof Date) || isNaN(dateObj.getTime())) return null;
                    try {
                        var parts = new Intl.DateTimeFormat('en-GB', {
                            timeZone: BD_TZ,
                            day: '2-digit',
                            month: 'short',
                            year: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit',
                            hour12: true
                        }).formatToParts(dateObj);
                        var map = {};
                        for (var i = 0; i < parts.length; i++) {
                            map[parts[i].type] = parts[i].value;
                        }
                        var period = String(map.dayPeriod || '').toUpperCase();
                        return map.day + ' ' + map.month + ' ' + map.year + ', ' + map.hour + ':' + map.minute + ' ' + period;
                    } catch (e) {
                        var shifted = new Date(dateObj.getTime() + BD_OFFSET_MIN * 60000);
                        var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
                        var dd = String(shifted.getUTCDate()).padStart(2, '0');
                        var mmm = months[shifted.getUTCMonth()];
                        var yyyy = shifted.getUTCFullYear();
                        var hh24 = shifted.getUTCHours();
                        var ampm = hh24 >= 12 ? 'PM' : 'AM';
                        var hh12 = String(hh24 % 12 || 12).padStart(2, '0');
                        var min = String(shifted.getUTCMinutes()).padStart(2, '0');
                        return dd + ' ' + mmm + ' ' + yyyy + ', ' + hh12 + ':' + min + ' ' + ampm;
                    }
                }

                window.mubkFormatBangladeshTime = function(input) {
                    if (input === null || input === undefined) return '';
                    var str = String(input).trim();
                    if (!str) return '';
                    // Numeric epoch millis or seconds
                    if (/^\d{10,13}$/.test(str)) {
                        var num = Number(str);
                        if (str.length === 10) num *= 1000;
                        var epFormatted = formatBdDate(new Date(num));
                        return epFormatted || str;
                    }
                    // ISO 8601 with explicit Z or offset (e.g., 2026-12-31T08:15:00Z or +00:00)
                    if (/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/i.test(str)) {
                        var normalizedIso = str.replace(' ', 'T');
                        var parsedIso = formatBdDate(new Date(normalizedIso));
                        return parsedIso || str;
                    }
                    // Leave already-localized human strings untouched (e.g. "31 Dec 2026, 02:15 PM")
                    return str;
                };

                // Default display-formatting calls to Asia/Dhaka ONLY when caller omitted timeZone
                if (!window.__MUBK_TZ_PATCHED__) {
                    window.__MUBK_TZ_PATCHED__ = true;

                    function withBdTz(opts) {
                        var copy = {};
                        if (opts && typeof opts === 'object') {
                            for (var k in opts) {
                                if (Object.prototype.hasOwnProperty.call(opts, k)) copy[k] = opts[k];
                            }
                        }
                        if (!copy.timeZone) {
                            copy.timeZone = BD_TZ;
                        }
                        return copy;
                    }

                    var origToLocaleString = Date.prototype.toLocaleString;
                    Date.prototype.toLocaleString = function(locales, options) {
                        return origToLocaleString.call(this, locales || 'en-GB', withBdTz(options));
                    };
                    var origToLocaleDateString = Date.prototype.toLocaleDateString;
                    Date.prototype.toLocaleDateString = function(locales, options) {
                        return origToLocaleDateString.call(this, locales || 'en-GB', withBdTz(options));
                    };
                    var origToLocaleTimeString = Date.prototype.toLocaleTimeString;
                    Date.prototype.toLocaleTimeString = function(locales, options) {
                        return origToLocaleTimeString.call(this, locales || 'en-GB', withBdTz(options));
                    };

                    if (typeof Intl !== 'undefined' && typeof Intl.DateTimeFormat === 'function') {
                        var OrigDTF = Intl.DateTimeFormat;
                        var WrappedDTF = function(locales, options) {
                            if (!(this instanceof WrappedDTF)) {
                                return new OrigDTF(locales, withBdTz(options));
                            }
                            return new OrigDTF(locales, withBdTz(options));
                        };
                        WrappedDTF.prototype = OrigDTF.prototype;
                        WrappedDTF.supportedLocalesOf = OrigDTF.supportedLocalesOf.bind(OrigDTF);
                        Intl.DateTimeFormat = WrappedDTF;
                    }
                }

                // Convert explicit UTC/ISO timestamps inside marked DOM elements
                var timeNodes = document.querySelectorAll('[data-bd-time], [data-utc-time], time[datetime], .mubk-notice-time span');
                for (var t = 0; t < timeNodes.length; t++) {
                    var node = timeNodes[t];
                    var raw = node.getAttribute('data-utc-time') || node.getAttribute('data-bd-time') || node.getAttribute('datetime') || (node.textContent || '').trim();
                    var converted = window.mubkFormatBangladeshTime(raw);
                    if (converted && converted !== (node.textContent || '').trim()) {
                        node.textContent = converted;
                    }
                }

                window.dispatchEvent(new CustomEvent('mubk:timezone-ready', {
                    detail: { timeZone: BD_TZ, offsetMinutes: BD_OFFSET_MIN }
                }));
            } catch (e) {}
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
    onFileChooserRequested: (ValueCallback<Array<Uri>>, WebChromeClient.FileChooserParams?) -> Unit,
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
    cookieManager.setCookie(
        "https://${PortalConfig.ALLOWED_HOST}",
        "app_timezone=${BangladeshTime.ZONE_ID}; Path=/; Secure; SameSite=Lax",
    )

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
            onFileChooserRequested(filePathCallback, fileChooserParams)
            return true
        }
    }

    webView.webViewClient = object : WebViewClient() {
        private var wasAuthenticatedSession = false

        private fun isAccountSwitchAuthUrl(rawUrl: String): Boolean {
            val path = runCatching { Uri.parse(rawUrl).path.orEmpty().lowercase() }.getOrDefault("")
            return path == "/login" ||
                path.startsWith("/user/login") ||
                path.startsWith("/user/register")
        }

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
            if (PortalConfig.isAuthenticatedPortalPath(currentUrl)) {
                wasAuthenticatedSession = true
            } else if (wasAuthenticatedSession && isAccountSwitchAuthUrl(currentUrl)) {
                view?.clearCache(true)
            }
            onPageStarted(currentUrl)
        }

        override fun onPageCommitVisible(view: WebView?, url: String?) {
            super.onPageCommitVisible(view, url)
            val currentUrl = url ?: return
            val isPaymentPage = PortalConfig.isPaymentGatewayUrl(currentUrl)
            jsBridge.isAllowedOrigin = PortalConfig.isExactPortalOrigin(currentUrl) && !isPaymentPage
            if (view != null) {
                injectWebViewCompatibilityFixes(view, jsBridge, currentUrl)
                if (!isPaymentPage) {
                    dispatchBangladeshTimeBridge(view, jsBridge)
                    dispatchLiveHeaderSync(view, jsBridge)
                    dispatchBiometricStatusToWebView(view, jsBridge)
                    dispatchPinPageBiometricBridge(view, jsBridge)
                }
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
                    if (PortalConfig.isAuthenticatedPortalPath(currentUrl)) {
                        // Re-apply once after late-running JS scripts (e.g. header.blade keepHeaderVisible)
                        view.postDelayed({
                            val activeUrl = view.url
                            if (activeUrl != null && !PortalConfig.isPaymentGatewayUrl(activeUrl)) {
                                injectWebViewCompatibilityFixes(view, jsBridge, activeUrl)
                            }
                        }, 300L)
                    }
                    dispatchBangladeshTimeBridge(view, jsBridge)
                    dispatchLiveHeaderSync(view, jsBridge)
                    dispatchBiometricStatusToWebView(view, jsBridge)
                    dispatchPinPageBiometricBridge(view, jsBridge)
                    val isAuthOrLogin = PortalConfig.isAuthOrPublicPath(currentUrl)
                    if (isAuthOrLogin) {
                        if (wasAuthenticatedSession && isAccountSwitchAuthUrl(currentUrl)) {
                            wasAuthenticatedSession = false
                            view.clearCache(true)
                            view.clearHistory()
                            view.evaluateJavascript(
                                "try{sessionStorage.clear();}catch(e){}",
                                null,
                            )
                        }
                        jsBridge.lastSyncedFcmToken = null
                        dispatchFcmTokenToWebView(view, jsBridge)
                    } else if (
                        jsBridge.tokenSnapshot.isNotBlank() &&
                        jsBridge.lastSyncedFcmToken != jsBridge.tokenSnapshot
                    ) {
                        dispatchFcmTokenToWebView(view, jsBridge)
                    }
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
    onHeaderProfileClick: () -> Unit = {},
    onHeaderHomeClick: () -> Unit = {},
    onHeaderNotifClick: () -> Unit = {},
    onHeaderLogoClick: () -> Unit = {},
    modifier: Modifier = Modifier,
) {
    val isPaymentPage = PortalConfig.isPaymentGatewayUrl(uiState.currentPageUrl)
    val showPersistentHeader = !isPaymentPage &&
        PortalConfig.isAuthenticatedPortalPath(uiState.currentPageUrl)

    // Ensure WebView re-computes viewport height cleanly whenever the native header shows/hides
    LaunchedEffect(showPersistentHeader, webView) {
        webView.post {
            webView.requestLayout()
            webView.invalidate()
        }
    }

    Box(modifier = modifier.fillMaxSize()) {
        Column(modifier = Modifier.fillMaxSize()) {
            // Instant (non-animated) top bar avoids mid-animation WebView compositor clip bugs
            if (showPersistentHeader) {
                PersistentPortalHeader(
                    headerState = uiState.headerState,
                    onProfileClick = onHeaderProfileClick,
                    onBrandClick = onHeaderHomeClick,
                    onNotificationsClick = onHeaderNotifClick,
                    onLogoClick = onHeaderLogoClick,
                )
            }

            Box(
                modifier = Modifier
                    .weight(1f)
                    .fillMaxWidth(),
            ) {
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
                            .fillMaxSize()
                            .testTag("portal_webview"),
                    )
                }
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

                Spacer(modifier = Modifier.height(14.dp))

                Surface(
                    shape = RoundedCornerShape(999.dp),
                    color = ComposeColor(0xFFFEF2F2),
                    border = BorderStroke(1.dp, ComposeColor(0xFFFECACA)),
                ) {
                    Row(
                        modifier = Modifier.padding(horizontal = 12.dp, vertical = 4.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Box(
                            modifier = Modifier
                                .size(7.dp)
                                .clip(CircleShape)
                                .background(ComposeColor(0xFFDC2626)),
                        )
                        Spacer(modifier = Modifier.width(6.dp))
                        Text(
                            text = stringResource(R.string.offline_status_chip),
                            color = ComposeColor(0xFFB91C1C),
                            fontSize = 11.5.sp,
                            fontWeight = FontWeight.Bold,
                        )
                    }
                }

                Spacer(modifier = Modifier.height(10.dp))

                Text(
                    text = stringResource(R.string.offline_title),
                    style = MaterialTheme.typography.titleLarge.copy(
                        fontWeight = FontWeight.ExtraBold,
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

@Composable
private fun PersistentPortalHeader(
    headerState: PortalHeaderState,
    onProfileClick: () -> Unit,
    onBrandClick: () -> Unit,
    onNotificationsClick: () -> Unit,
    onLogoClick: () -> Unit,
) {
    val displayTitle = headerState.brandTitle
        .ifBlank { stringResource(R.string.app_name) }

    var bdClockText by remember { mutableStateOf(BangladeshTime.formatHeaderClock()) }
    LaunchedEffect(Unit) {
        while (true) {
            val now = System.currentTimeMillis()
            bdClockText = BangladeshTime.formatHeaderClock(now)
            delay(BangladeshTime.millisUntilNextMinute(now))
        }
    }
    val bdClockCd = stringResource(R.string.cd_header_bd_time, bdClockText)

    Surface(
        color = ComposeColor.White,
        shadowElevation = 2.dp,
        modifier = Modifier
            .fillMaxWidth()
            .testTag("persistent_header_bar"),
    ) {
        Column(modifier = Modifier.fillMaxWidth()) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .height(64.dp)
                    .padding(horizontal = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                // Left: Profile Avatar Circle (48.dp touch target, 40.dp visual circle)
                val avatarUrl = headerState.avatarUrl?.trim()?.takeIf { it.startsWith("https://") }
                val avatarContext = LocalContext.current
                var avatarLoadFailed by remember(avatarUrl) { mutableStateOf(false) }
                val avatarRequest = remember(avatarUrl, avatarContext) {
                    avatarUrl?.let { url ->
                        ImageRequest.Builder(avatarContext)
                            .data(url)
                            .crossfade(true)
                            .apply {
                                val host = runCatching { Uri.parse(url).host?.lowercase() }.getOrNull()
                                if (host == PortalConfig.ALLOWED_HOST.lowercase()) {
                                    val cookie = runCatching { CookieManager.getInstance().getCookie(url) }.getOrNull()
                                    if (!cookie.isNullOrBlank()) {
                                        addHeader("Cookie", cookie)
                                    }
                                }
                            }
                            .build()
                    }
                }
                IconButton(
                    onClick = onProfileClick,
                    modifier = Modifier.testTag("header_profile_button"),
                ) {
                    Box(
                        contentAlignment = Alignment.Center,
                        modifier = Modifier
                            .size(40.dp)
                            .clip(CircleShape)
                            .background(ComposeColor(0xFFF1F5F9))
                            .border(2.dp, ComposeColor(0xFF0F2B5B), CircleShape),
                    ) {
                        Icon(
                            imageVector = Icons.Rounded.Person,
                            contentDescription = if (avatarRequest == null || avatarLoadFailed) {
                                stringResource(R.string.cd_header_profile)
                            } else {
                                null
                            },
                            tint = ComposeColor(0xFF0F172A),
                            modifier = Modifier.size(22.dp),
                        )
                        if (avatarRequest != null && !avatarLoadFailed) {
                            AsyncImage(
                                model = avatarRequest,
                                contentDescription = stringResource(R.string.cd_header_profile),
                                contentScale = ContentScale.Crop,
                                onError = { avatarLoadFailed = true },
                                onSuccess = { avatarLoadFailed = false },
                                modifier = Modifier
                                    .fillMaxSize()
                                    .clip(CircleShape),
                            )
                        }
                    }
                }

                // Center: Bold Royal Blue Brand Name + Live Bangladesh Time (tap returns to Dashboard)
                Box(
                    contentAlignment = Alignment.Center,
                    modifier = Modifier
                        .weight(1f)
                        .height(52.dp)
                        .clip(RoundedCornerShape(10.dp))
                        .clickable(
                            role = Role.Button,
                            onClick = onBrandClick,
                        )
                        .padding(horizontal = 6.dp)
                        .testTag("header_brand_title"),
                ) {
                    Column(horizontalAlignment = Alignment.CenterHorizontally) {
                        Text(
                            text = displayTitle,
                            color = ComposeColor(0xFF1D4ED8),
                            fontSize = 17.sp,
                            fontWeight = FontWeight.ExtraBold,
                            letterSpacing = 0.3.sp,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis,
                            textAlign = TextAlign.Center,
                        )
                        Row(
                            verticalAlignment = Alignment.CenterVertically,
                            modifier = Modifier
                                .testTag("header_bd_clock")
                                .semantics { contentDescription = bdClockCd },
                        ) {
                            Box(
                                modifier = Modifier
                                    .size(5.dp)
                                    .clip(CircleShape)
                                    .background(ComposeColor(0xFF059669)),
                            )
                            Spacer(modifier = Modifier.width(4.dp))
                            Text(
                                text = "$bdClockText (${BangladeshTime.SHORT_LABEL})",
                                color = ComposeColor(0xFF475569),
                                fontSize = 10.5.sp,
                                fontWeight = FontWeight.SemiBold,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                            )
                        }
                    }
                }

                // Right: Notice/Chat Bubble Button + Circular Site Logo Button
                Row(verticalAlignment = Alignment.CenterVertically) {
                    IconButton(
                        onClick = onNotificationsClick,
                        modifier = Modifier.testTag("header_notif_button"),
                    ) {
                        Box(
                            contentAlignment = Alignment.Center,
                            modifier = Modifier.size(42.dp),
                        ) {
                            Box(
                                contentAlignment = Alignment.Center,
                                modifier = Modifier
                                    .size(38.dp)
                                    .clip(CircleShape)
                                    .background(ComposeColor(0xFFF8FAFC))
                                    .border(1.dp, ComposeColor(0xFFE2E8F0), CircleShape),
                            ) {
                                Icon(
                                    imageVector = Icons.Outlined.ChatBubbleOutline,
                                    contentDescription = stringResource(R.string.cd_header_notifications),
                                    tint = ComposeColor(0xFF334155),
                                    modifier = Modifier.size(19.dp),
                                )
                            }

                            if (headerState.unreadNoticeCount > 0) {
                                Box(
                                    contentAlignment = Alignment.Center,
                                    modifier = Modifier
                                        .align(Alignment.TopEnd)
                                        .offset(x = 1.dp, y = (-1).dp)
                                        .background(ComposeColor(0xFFE11D48), CircleShape)
                                        .border(1.5.dp, ComposeColor.White, CircleShape)
                                        .padding(horizontal = 4.dp, vertical = 1.dp),
                                ) {
                                    Text(
                                        text = if (headerState.unreadNoticeCount > 99) "99+" else headerState.unreadNoticeCount.toString(),
                                        color = ComposeColor.White,
                                        fontSize = 9.sp,
                                        fontWeight = FontWeight.ExtraBold,
                                        lineHeight = 10.sp,
                                    )
                                }
                            }
                        }
                    }

                    IconButton(
                        onClick = onLogoClick,
                        modifier = Modifier.testTag("header_logo_button"),
                    ) {
                        Box(
                            contentAlignment = Alignment.Center,
                            modifier = Modifier
                                .size(38.dp)
                                .clip(CircleShape)
                                .background(ComposeColor(0xFF0F172A))
                                .border(2.dp, ComposeColor(0xFF1E293B), CircleShape),
                        ) {
                            AsyncImage(
                                model = headerState.logoUrl ?: R.drawable.img_mubarak_logo,
                                contentDescription = stringResource(R.string.cd_header_level_logo),
                                placeholder = painterResource(R.drawable.img_mubarak_logo),
                                error = painterResource(R.drawable.img_mubarak_logo),
                                fallback = painterResource(R.drawable.img_mubarak_logo),
                                contentScale = ContentScale.Crop,
                                modifier = Modifier
                                    .fillMaxSize()
                                    .clip(CircleShape),
                            )
                        }
                    }
                }
            }
            HorizontalDivider(
                thickness = 1.dp,
                color = ComposeColor(0xFFE5EAF2),
            )
        }
    }
}
