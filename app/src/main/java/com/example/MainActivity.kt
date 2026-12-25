package com.example

import android.Manifest
import android.annotation.SuppressLint
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.Settings
import android.view.ViewGroup
import android.webkit.ValueCallback
import android.webkit.WebView
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeOut
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawing
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.data.PortalConfig
import com.example.ui.PortalViewModel
import com.example.ui.screens.MubkJsBridge
import com.example.ui.screens.PortalScreen
import com.example.ui.screens.SplashScreen
import com.example.ui.screens.createConfiguredWebView
import com.example.ui.screens.dispatchFcmTokenToWebView
import com.example.ui.theme.MubkPortalTheme
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

class MainActivity : ComponentActivity() {

    private val viewModel: PortalViewModel by viewModels()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        viewModel.handleIncomingIntent(intent)

        setContent {
            MubkPortalTheme {
                var showSplash by remember { mutableStateOf(true) }

                LaunchedEffect(Unit) {
                    delay(1800L)
                    showSplash = false
                }

                Box(modifier = Modifier.fillMaxSize()) {
                    MubarakTelecomApp(
                        viewModel = viewModel,
                        isSplashVisible = showSplash,
                    )
                    AnimatedVisibility(
                        visible = showSplash,
                        exit = fadeOut(animationSpec = tween(durationMillis = 420)),
                    ) {
                        SplashScreen()
                    }
                }
            }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        viewModel.handleIncomingIntent(intent)
    }
}

@SuppressLint("HardwareIds")
@Composable
private fun MubarakTelecomApp(
    viewModel: PortalViewModel,
    isSplashVisible: Boolean,
) {
    val uiState by viewModel.uiState.collectAsStateWithLifecycle()
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val snackbarHostState = remember { SnackbarHostState() }
    val coroutineScope = rememberCoroutineScope()

    var pendingFileCallback by remember { mutableStateOf<ValueCallback<Array<Uri>>?>(null) }

    val filePickerLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.OpenMultipleDocuments(),
    ) { uris ->
        pendingFileCallback?.onReceiveValue(uris.toTypedArray())
        pendingFileCallback = null
    }

    val notificationPermissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestPermission(),
    ) { granted ->
        viewModel.onPermissionResult(granted)
        if (granted) {
            viewModel.refreshFcmToken()
        }
    }

    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_RESUME) {
                viewModel.refreshEnvironmentStatus()
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    // Request notification permission on Android 13+ after splash finishes
    var askedPermissionOnce by remember { mutableStateOf(false) }
    LaunchedEffect(isSplashVisible) {
        if (!isSplashVisible && !askedPermissionOnce && Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU && !uiState.hasNotificationPermission) {
            askedPermissionOnce = true
            notificationPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    val jsBridge = remember(context.packageName) {
        val androidId = runCatching {
            Settings.Secure.getString(context.contentResolver, Settings.Secure.ANDROID_ID)
        }.getOrNull().orEmpty()
        val deviceName = listOfNotNull(
            Build.MANUFACTURER?.takeIf { it.isNotBlank() },
            Build.MODEL?.takeIf { it.isNotBlank() },
        ).joinToString(" ").trim()

        MubkJsBridge(
            packageName = context.packageName,
            deviceId = androidId,
            deviceName = deviceName,
            appVersion = BuildConfig.VERSION_NAME,
        )
    }

    var webViewGeneration by remember { mutableStateOf(0) }
    var recoveryUrl by remember { mutableStateOf(PortalConfig.LOGIN_URL) }

    val webView = remember(context, webViewGeneration) {
        WebView(context).also { wv ->
            createConfiguredWebView(
                webView = wv,
                jsBridge = jsBridge,
                onPageStarted = viewModel::onPageStarted,
                onPageFinished = viewModel::onPageFinished,
                onProgressChanged = viewModel::onProgressChanged,
                onPageError = viewModel::onPageError,
                onFileChooserRequested = { callback ->
                    pendingFileCallback?.onReceiveValue(null)
                    pendingFileCallback = callback
                    filePickerLauncher.launch(arrayOf("image/*", "application/pdf", "*/*"))
                },
                onOpenExternalLink = { uri ->
                    openExternalUri(context, uri) {
                        coroutineScope.launch {
                            snackbarHostState.showSnackbar(
                                context.getString(R.string.msg_external_app_missing)
                            )
                        }
                    }
                },
                onExternalAppMissing = {
                    coroutineScope.launch {
                        snackbarHostState.showSnackbar(
                            context.getString(R.string.msg_external_app_missing)
                        )
                    }
                },
                onRendererGone = { failedUrl ->
                    recoveryUrl = PortalConfig.resolveTrustedUrlOrDefault(failedUrl)
                    pendingFileCallback?.onReceiveValue(null)
                    pendingFileCallback = null
                    viewModel.clearPageError()
                    webViewGeneration += 1
                },
            )
            wv.loadUrl(recoveryUrl)
        }
    }

    // Keep JS bridge synced and immediately push fresh FCM token to dashboard once permitted
    LaunchedEffect(uiState.fcmToken, uiState.hasNotificationPermission, webView) {
        val latest = uiState.fcmToken.orEmpty()
        jsBridge.tokenSnapshot = latest
        jsBridge.hasNotificationPermission = uiState.hasNotificationPermission
        if (latest.isNotBlank() && uiState.hasNotificationPermission) {
            dispatchFcmTokenToWebView(webView, jsBridge)
        }
    }

    DisposableEffect(webView) {
        onDispose {
            pendingFileCallback?.onReceiveValue(null)
            pendingFileCallback = null
            runCatching {
                (webView.parent as? ViewGroup)?.removeView(webView)
                webView.removeJavascriptInterface("MubkApp")
                webView.stopLoading()
                webView.destroy()
            }
        }
    }

    // Open notification deep-link URLs directly inside the dashboard WebView
    LaunchedEffect(uiState.pendingWebUrl) {
        val nextUrl = uiState.pendingWebUrl ?: return@LaunchedEffect
        if (PortalConfig.isTrustedPortalUrl(nextUrl)) {
            viewModel.clearPageError()
            webView.loadUrl(nextUrl)
        }
        viewModel.consumePendingWebUrl()
    }

    BackHandler(enabled = uiState.canGoBack) {
        webView.goBack()
        viewModel.onNavStateChanged(webView.canGoBack(), webView.canGoForward())
    }

    Scaffold(
        modifier = Modifier.fillMaxSize(),
        contentWindowInsets = WindowInsets.safeDrawing,
        snackbarHost = { SnackbarHost(hostState = snackbarHostState) },
    ) { innerPadding ->
        PortalScreen(
            uiState = uiState,
            webView = webView,
            onReloadClick = {
                viewModel.clearPageError()
                webView.reload()
            },
            modifier = Modifier.padding(innerPadding),
        )
    }
}

private fun openExternalUri(
    context: Context,
    uri: Uri,
    onMissingApp: () -> Unit,
) {
    if (!PortalConfig.isSafeExternalUrl(uri.toString())) return
    try {
        context.startActivity(Intent(Intent.ACTION_VIEW, uri))
    } catch (_: ActivityNotFoundException) {
        onMissingApp()
    }
}
