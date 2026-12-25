package com.example.ui.screens

import android.annotation.SuppressLint
import android.content.ActivityNotFoundException
import android.content.Intent
import android.graphics.Bitmap
import android.net.Uri
import android.os.Build
import android.util.Log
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
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.Button
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalInspectionMode
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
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
    @Volatile var tokenSnapshot: String = "",
    @Volatile var isAllowedOrigin: Boolean = false,
    @Volatile var hasNotificationPermission: Boolean = false,
    @Volatile var isBiometricSupported: Boolean = false,
    @Volatile var isBiometricLockEnabledFlag: Boolean = false,
) {
    internal fun userAgentVersion(): String = appVersion.ifBlank { "1.0" }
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
    fun isNativeApp(): Boolean = true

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

            // Attach fcm_token to any /user/logout form so backend marks is_active = 0 on logout
            try {
                var forms = document.querySelectorAll('form[action*="/user/logout"], form[action$="/logout"]');
                forms.forEach(function(form) {
                    var existing = form.querySelector('input[name="fcm_token"]');
                    if (!existing) {
                        existing = document.createElement('input');
                        existing.type = 'hidden';
                        existing.name = 'fcm_token';
                        form.appendChild(existing);
                    }
                    existing.value = payload.fcm_token;
                });
            } catch (e) {}

            // Sync to MySQL fcm_tokens only after login AND notification permission is granted
            if (!$permissionGranted) {
                return;
            }

            var path = window.location.pathname || '';
            var isPublicOrAuthPage =
                path === '/' ||
                path === '/login' ||
                path === '/about' ||
                path === '/contact' ||
                path.indexOf('/user/login') === 0 ||
                path.indexOf('/user/register') === 0 ||
                path.indexOf('/user/quick-pin-login') === 0 ||
                path.indexOf('/uaer-apps') === 0 ||
                path.indexOf('/app') === 0;

            if (isPublicOrAuthPage || !path.startsWith('/user/')) return;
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
    val cookieManager = CookieManager.getInstance()
    cookieManager.setAcceptCookie(true)
    cookieManager.setAcceptThirdPartyCookies(webView, true)

    webView.settings.apply {
        javaScriptEnabled = true
        domStorageEnabled = true
        databaseEnabled = true
        allowFileAccess = false
        allowContentAccess = false
        mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
        useWideViewPort = true
        loadWithOverviewMode = true
        setSupportZoom(false)
        builtInZoomControls = false
        displayZoomControls = false
        cacheMode = WebSettings.LOAD_DEFAULT
        mediaPlaybackRequiresUserGesture = false
        userAgentString = "$userAgentString MubarakTelecomApp/${jsBridge.userAgentVersion()}"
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

            if (PortalConfig.isTrustedPortalUrl(urlString)) {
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
            jsBridge.isAllowedOrigin = PortalConfig.isExactPortalOrigin(currentUrl)
            onPageStarted(currentUrl)
        }

        override fun onPageFinished(view: WebView?, url: String?) {
            val currentUrl = url ?: PortalConfig.LOGIN_URL
            jsBridge.isAllowedOrigin = PortalConfig.isExactPortalOrigin(currentUrl)
            CookieManager.getInstance().flush()
            onPageFinished(
                currentUrl,
                view?.title,
                view?.canGoBack() == true,
                view?.canGoForward() == true,
            )
            if (view != null) {
                dispatchBiometricStatusToWebView(view, jsBridge)
                dispatchFcmTokenToWebView(view, jsBridge)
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
    Box(modifier = modifier.fillMaxSize()) {
        key(webView) {
            AndroidView(
                factory = { webView },
                modifier = Modifier
                    .fillMaxSize()
                    .testTag("portal_webview"),
            )
        }

        // Subtle thin top progress indicator visible only during page load
        AnimatedVisibility(
            visible = uiState.isLoadingPage && uiState.pageProgress in 1..99 && !uiState.hasLoadError,
            enter = fadeIn(),
            exit = fadeOut(),
            modifier = Modifier.align(Alignment.TopCenter),
        ) {
            LinearProgressIndicator(
                progress = { (uiState.pageProgress.coerceIn(5, 100)) / 100f },
                modifier = Modifier
                    .fillMaxWidth()
                    .height(2.5.dp),
                color = MaterialTheme.colorScheme.primary,
                trackColor = MaterialTheme.colorScheme.primaryContainer.copy(alpha = 0.35f),
            )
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
    val previewPainter = if (LocalInspectionMode.current) {
        painterResource(R.drawable.img_offline_art)
    } else {
        null
    }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .padding(24.dp),
        contentAlignment = Alignment.Center,
    ) {
        Column(
            modifier = Modifier.widthIn(max = 420.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            AsyncImage(
                model = R.drawable.img_offline_art,
                contentDescription = stringResource(R.string.cd_offline_art),
                placeholder = previewPainter,
                error = previewPainter,
                contentScale = ContentScale.Crop,
                modifier = Modifier
                    .fillMaxWidth(0.82f)
                    .aspectRatio(4f / 3f)
                    .clip(RoundedCornerShape(20.dp)),
            )

            Spacer(modifier = Modifier.height(20.dp))

            Text(
                text = stringResource(R.string.offline_title),
                style = MaterialTheme.typography.headlineSmall,
                color = MaterialTheme.colorScheme.onBackground,
                textAlign = TextAlign.Center,
            )

            Spacer(modifier = Modifier.height(8.dp))

            Text(
                text = stringResource(R.string.offline_subtitle),
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                textAlign = TextAlign.Center,
            )

            Spacer(modifier = Modifier.height(24.dp))

            Button(
                onClick = onRetryClick,
                modifier = Modifier
                    .fillMaxWidth()
                    .height(50.dp)
                    .testTag("btn_retry_portal"),
                shape = RoundedCornerShape(14.dp),
            ) {
                Icon(
                    imageVector = Icons.Filled.Refresh,
                    contentDescription = null,
                    modifier = Modifier.size(18.dp),
                )
                Spacer(modifier = Modifier.size(8.dp))
                Text(text = stringResource(R.string.btn_retry))
            }
        }
    }
}
