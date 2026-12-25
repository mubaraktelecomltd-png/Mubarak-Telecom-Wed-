package com.example

import android.Manifest
import android.annotation.SuppressLint
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.SystemClock
import android.provider.Settings
import android.view.HapticFeedbackConstants
import android.view.ViewGroup
import android.webkit.ValueCallback
import android.webkit.WebView
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.biometric.BiometricPrompt
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawing
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.core.view.WindowCompat
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.fragment.app.FragmentActivity
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.data.PortalConfig
import com.example.security.BiometricHelper
import com.example.ui.PortalViewModel
import com.example.ui.screens.BiometricLockScreen
import com.example.ui.screens.MubkJsBridge
import com.example.ui.screens.PortalScreen
import com.example.ui.screens.SplashScreen
import com.example.ui.screens.createConfiguredWebView
import com.example.ui.screens.dispatchBiometricStatusToWebView
import com.example.ui.screens.dispatchFcmTokenToWebView
import com.example.ui.screens.invokeBiometricJsCallback
import com.example.ui.theme.MubkPortalTheme
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

class MainActivity : FragmentActivity() {

    private val viewModel: PortalViewModel by viewModels()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        viewModel.handleIncomingIntent(intent)

        setContent {
            MubkPortalTheme {
                var showSplash by remember { mutableStateOf(true) }

                LaunchedEffect(showSplash) {
                    val controller = WindowCompat.getInsetsController(window, window.decorView)
                    controller.isAppearanceLightStatusBars = !showSplash
                    controller.isAppearanceLightNavigationBars = !showSplash
                }

                LaunchedEffect(Unit) {
                    delay(8000L)
                    showSplash = false
                }

                Box(modifier = Modifier.fillMaxSize()) {
                    MubarakTelecomApp(
                        activity = this@MainActivity,
                        viewModel = viewModel,
                        isSplashVisible = showSplash,
                    )
                    AnimatedVisibility(
                        visible = showSplash,
                        exit = fadeOut(animationSpec = tween(durationMillis = 420)),
                    ) {
                        SplashScreen(durationMillis = 8000)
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
    activity: FragmentActivity,
    viewModel: PortalViewModel,
    isSplashVisible: Boolean,
) {
    val uiState by viewModel.uiState.collectAsStateWithLifecycle()
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val snackbarHostState = remember { SnackbarHostState() }
    val coroutineScope = rememberCoroutineScope()

    var pendingFileCallback by remember { mutableStateOf<ValueCallback<Array<Uri>>?>(null) }
    var webViewRef by remember { mutableStateOf<WebView?>(null) }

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

    val triggerBiometricUnlock: () -> Unit = remember(activity, viewModel) {
        {
            viewModel.setBiometricError(null)
            BiometricHelper.authenticate(
                activity = activity,
                onSuccess = {
                    viewModel.unlockApp()
                },
                onError = { errorCode, message ->
                    if (errorCode == BiometricPrompt.ERROR_NEGATIVE_BUTTON) {
                        viewModel.usePasswordFallback()
                    } else if (errorCode != BiometricPrompt.ERROR_USER_CANCELED) {
                        viewModel.setBiometricError(message)
                    }
                },
                onFailed = {
                    viewModel.setBiometricError(
                        activity.getString(R.string.biometric_msg_failed)
                    )
                },
            )
        }
    }

    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            when (event) {
                Lifecycle.Event.ON_STOP -> viewModel.onAppBackgrounded()
                Lifecycle.Event.ON_START -> viewModel.onAppForegrounded()
                Lifecycle.Event.ON_RESUME -> viewModel.refreshEnvironmentStatus()
                else -> Unit
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    // Auto-show native BiometricPrompt when locked after splash finishes
    var lastAutoPromptLockedState by remember { mutableStateOf(false) }
    LaunchedEffect(isSplashVisible, uiState.isAppLocked) {
        if (!isSplashVisible && uiState.isAppLocked && !lastAutoPromptLockedState) {
            lastAutoPromptLockedState = true
            triggerBiometricUnlock()
        } else if (!uiState.isAppLocked) {
            lastAutoPromptLockedState = false
        }
    }

    // Request notification permission on Android 13+ after splash finishes and app is unlocked
    var askedPermissionOnce by remember { mutableStateOf(false) }
    LaunchedEffect(isSplashVisible, uiState.isAppLocked) {
        if (
            !isSplashVisible &&
            !uiState.isAppLocked &&
            !askedPermissionOnce &&
            Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
            !uiState.hasNotificationPermission
        ) {
            askedPermissionOnce = true
            notificationPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    val jsBridge = remember(context.packageName, activity) {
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
            onRequestBiometricAuth = { callbackName ->
                activity.runOnUiThread {
                    BiometricHelper.authenticate(
                        activity = activity,
                        negativeButtonText = activity.getString(R.string.biometric_prompt_web_negative),
                        onSuccess = {
                            viewModel.unlockApp()
                            webViewRef?.let { wv ->
                                invokeBiometricJsCallback(wv, callbackName, true, "ok")
                            }
                        },
                        onError = { _, message ->
                            webViewRef?.let { wv ->
                                invokeBiometricJsCallback(wv, callbackName, false, message)
                            }
                        },
                    )
                }
            },
            onSetBiometricLockEnabled = { enabled ->
                activity.runOnUiThread {
                    if (enabled && BiometricHelper.canAuthenticate(activity)) {
                        viewModel.enableBiometricLock()
                    } else if (!enabled) {
                        viewModel.disableBiometricLock()
                    }
                }
            },
            onHapticFeedback = {
                activity.runOnUiThread {
                    webViewRef?.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                }
            },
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

    DisposableEffect(webView) {
        webViewRef = webView
        onDispose {
            if (webViewRef === webView) webViewRef = null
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

    // Keep JS bridge synced with biometric availability and lock setting
    LaunchedEffect(uiState.isBiometricSupported, uiState.isBiometricLockEnabled, webView) {
        jsBridge.isBiometricSupported = uiState.isBiometricSupported
        jsBridge.isBiometricLockEnabledFlag = uiState.isBiometricLockEnabled
        dispatchBiometricStatusToWebView(webView, jsBridge)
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

    // Open notification deep-link URLs directly inside the dashboard WebView
    LaunchedEffect(uiState.pendingWebUrl) {
        val nextUrl = uiState.pendingWebUrl ?: return@LaunchedEffect
        if (PortalConfig.isTrustedPortalUrl(nextUrl)) {
            viewModel.clearPageError()
            webView.loadUrl(nextUrl)
        }
        viewModel.consumePendingWebUrl()
    }

    var lastBackPressedAt by remember { mutableLongStateOf(0L) }
    BackHandler(enabled = !uiState.isAppLocked && !isSplashVisible) {
        if (uiState.canGoBack) {
            webView.goBack()
            viewModel.onNavStateChanged(webView.canGoBack(), webView.canGoForward())
        } else {
            val now = SystemClock.elapsedRealtime()
            if (now - lastBackPressedAt < 2000L) {
                activity.finish()
            } else {
                lastBackPressedAt = now
                coroutineScope.launch {
                    snackbarHostState.showSnackbar(
                        context.getString(R.string.msg_press_back_again)
                    )
                }
            }
        }
    }

    Box(modifier = Modifier.fillMaxSize()) {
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

        AnimatedVisibility(
            visible = uiState.isAppLocked,
            enter = fadeIn(animationSpec = tween(durationMillis = 200)),
            exit = fadeOut(animationSpec = tween(durationMillis = 250)),
        ) {
            BiometricLockScreen(
                errorMessage = uiState.biometricError,
                onUnlockClick = triggerBiometricUnlock,
                onUsePasswordClick = { viewModel.usePasswordFallback() },
            )
        }
    }

    // One-time prompt to enable native fingerprint lock after first successful login
    if (uiState.showEnableBiometricDialog && !uiState.isAppLocked && !isSplashVisible) {
        AlertDialog(
            onDismissRequest = { viewModel.dismissEnableBiometricDialog() },
            title = { Text(text = stringResource(R.string.biometric_enable_dialog_title)) },
            text = { Text(text = stringResource(R.string.biometric_enable_dialog_body)) },
            confirmButton = {
                Button(
                    onClick = {
                        viewModel.dismissEnableBiometricDialog()
                        BiometricHelper.authenticate(
                            activity = activity,
                            onSuccess = {
                                viewModel.enableBiometricLock()
                                coroutineScope.launch {
                                    snackbarHostState.showSnackbar(
                                        context.getString(R.string.biometric_msg_enabled)
                                    )
                                }
                            },
                            onError = { _, _ -> },
                        )
                    },
                    modifier = Modifier.testTag("btn_biometric_dialog_enable"),
                ) {
                    Text(text = stringResource(R.string.biometric_enable_confirm))
                }
            },
            dismissButton = {
                TextButton(
                    onClick = { viewModel.dismissEnableBiometricDialog() },
                    modifier = Modifier.testTag("btn_biometric_dialog_cancel"),
                ) {
                    Text(text = stringResource(R.string.biometric_enable_cancel))
                }
            },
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
