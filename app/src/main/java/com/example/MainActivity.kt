package com.example

import android.Manifest
import android.annotation.SuppressLint
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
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
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.biometric.BiometricPrompt
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.scaleOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawing
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.WifiOff
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Snackbar
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.SnackbarResult
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat
import androidx.core.view.WindowCompat
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.fragment.app.FragmentActivity
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.data.PortalConfig
import com.example.security.BiometricHelper
import com.example.ui.PortalViewModel
import com.example.ui.screens.BiometricEnableDialog
import com.example.ui.screens.BiometricLockScreen
import com.example.ui.screens.CameraPermissionRationaleDialog
import com.example.ui.screens.ContactPermissionRationaleDialog
import com.example.ui.screens.ContactPickerDialog
import com.example.ui.screens.MediaUploadSourceDialog
import com.example.ui.screens.MubkJsBridge
import com.example.ui.screens.PortalScreen
import com.example.ui.screens.SplashScreen
import com.example.ui.screens.WebFileUploadRequest
import com.example.ui.screens.createTempCameraImageUri
import com.example.ui.screens.createConfiguredWebView
import com.example.ui.screens.dispatchBiometricStatusToWebView
import com.example.ui.screens.dispatchFcmTokenToWebView
import com.example.ui.screens.dispatchPickedContactToWebView
import com.example.ui.screens.dispatchPinPageBiometricBridge
import com.example.ui.screens.invokeBiometricJsCallback
import com.example.ui.screens.registerNativeBiometricWithPortal
import com.example.ui.screens.triggerPinPageAutoBiometric
import com.example.ui.theme.MubkPortalTheme
import com.example.util.NetworkMonitor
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
                val appUiState by viewModel.uiState.collectAsStateWithLifecycle()
                var showSplash by remember { mutableStateOf(true) }
                var minSplashElapsed by remember { mutableStateOf(false) }
                var splashRefreshCount by remember { mutableStateOf(0) }

                LaunchedEffect(showSplash) {
                    val controller = WindowCompat.getInsetsController(window, window.decorView)
                    controller.isAppearanceLightStatusBars = !showSplash
                    controller.isAppearanceLightNavigationBars = !showSplash
                }

                // Minimum graceful display for the orbital loader + safety max cap
                LaunchedEffect(Unit) {
                    delay(2100L)
                    minSplashElapsed = true
                    delay(3100L)
                    showSplash = false
                }

                // Dismiss smoothly once portal finishes loading after the minimum window
                LaunchedEffect(
                    minSplashElapsed,
                    appUiState.isLoadingPage,
                    appUiState.pageProgress,
                    appUiState.hasLoadError,
                ) {
                    val portalReady = (!appUiState.isLoadingPage && appUiState.pageProgress >= 100) ||
                        appUiState.hasLoadError
                    if (minSplashElapsed && portalReady) {
                        showSplash = false
                    }
                }

                LaunchedEffect(splashRefreshCount) {
                    if (splashRefreshCount > 0) {
                        delay(750L)
                        showSplash = false
                    }
                }

                Box(modifier = Modifier.fillMaxSize()) {
                    MubarakTelecomApp(
                        activity = this@MainActivity,
                        viewModel = viewModel,
                        isSplashVisible = showSplash,
                        splashRefreshCount = splashRefreshCount,
                    )
                    AnimatedVisibility(
                        visible = showSplash,
                        exit = fadeOut(animationSpec = tween(durationMillis = 380)) +
                            scaleOut(
                                targetScale = 1.03f,
                                animationSpec = tween(durationMillis = 380),
                            ),
                    ) {
                        SplashScreen(
                            onRefreshClick = {
                                splashRefreshCount += 1
                            },
                        )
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
    splashRefreshCount: Int,
) {
    val uiState by viewModel.uiState.collectAsStateWithLifecycle()
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val snackbarHostState = remember { SnackbarHostState() }
    val coroutineScope = rememberCoroutineScope()

    var pendingFileCallback by remember { mutableStateOf<ValueCallback<Array<Uri>>?>(null) }
    var pendingUploadRequest by remember { mutableStateOf<WebFileUploadRequest?>(null) }
    var pendingCameraUri by remember { mutableStateOf<Uri?>(null) }
    var showMediaUploadDialog by remember { mutableStateOf(false) }
    var showCameraPermissionDialog by remember { mutableStateOf(false) }
    var cameraPermissionPermanentlyDenied by remember { mutableStateOf(false) }
    var webViewRef by remember { mutableStateOf<WebView?>(null) }
    val isOnline by remember(context) {
        NetworkMonitor.observeConnectivity(context)
    }.collectAsStateWithLifecycle(initialValue = NetworkMonitor.isCurrentlyOnline(context))
    var wasOffline by remember { mutableStateOf(false) }

    val deliverPickedUris: (Array<Uri>?) -> Unit = remember {
        { uris ->
            pendingFileCallback?.onReceiveValue(uris)
            pendingFileCallback = null
            pendingUploadRequest = null
            pendingCameraUri = null
        }
    }

    val singlePhotoPickerLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.PickVisualMedia(),
    ) { uri ->
        deliverPickedUris(if (uri != null) arrayOf(uri) else null)
    }

    val multiPhotoPickerLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.PickMultipleVisualMedia(maxItems = 10),
    ) { uris ->
        deliverPickedUris(if (uris.isNotEmpty()) uris.toTypedArray() else null)
    }

    val cameraCaptureLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.TakePicture(),
    ) { saved ->
        val captured = pendingCameraUri
        deliverPickedUris(if (saved && captured != null) arrayOf(captured) else null)
    }

    val singleDocumentLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.OpenDocument(),
    ) { uri ->
        deliverPickedUris(if (uri != null) arrayOf(uri) else null)
    }

    val multiDocumentLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.OpenMultipleDocuments(),
    ) { uris ->
        deliverPickedUris(if (uris.isNotEmpty()) uris.toTypedArray() else null)
    }

    val launchGalleryPicker: () -> Unit = remember(context) {
        {
            showMediaUploadDialog = false
            showCameraPermissionDialog = false
            val allowMultiple = pendingUploadRequest?.allowMultiple == true
            val request = PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)
            val launched = runCatching {
                if (allowMultiple) {
                    multiPhotoPickerLauncher.launch(request)
                } else {
                    singlePhotoPickerLauncher.launch(request)
                }
            }.isSuccess
            if (!launched) {
                deliverPickedUris(null)
                coroutineScope.launch {
                    snackbarHostState.showSnackbar(
                        context.getString(R.string.media_picker_open_failed)
                    )
                }
            }
        }
    }

    val launchCameraCapture: () -> Unit = remember(context) {
        {
            showMediaUploadDialog = false
            showCameraPermissionDialog = false
            val tempUri = createTempCameraImageUri(context)
            if (tempUri == null) {
                deliverPickedUris(null)
                coroutineScope.launch {
                    snackbarHostState.showSnackbar(
                        context.getString(R.string.camera_capture_failed)
                    )
                }
            } else {
                pendingCameraUri = tempUri
                val launched = runCatching { cameraCaptureLauncher.launch(tempUri) }.isSuccess
                if (!launched) {
                    deliverPickedUris(null)
                    coroutineScope.launch {
                        snackbarHostState.showSnackbar(
                            context.getString(R.string.camera_capture_failed)
                        )
                    }
                }
            }
        }
    }

    val cameraPermissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestPermission(),
    ) { granted ->
        if (granted) {
            cameraPermissionPermanentlyDenied = false
            launchCameraCapture()
        } else {
            val canAskAgain = ActivityCompat.shouldShowRequestPermissionRationale(
                activity,
                Manifest.permission.CAMERA,
            )
            cameraPermissionPermanentlyDenied = !canAskAgain
            showCameraPermissionDialog = true
        }
    }

    val openCameraWithPermission: () -> Unit = remember(context) {
        {
            showMediaUploadDialog = false
            val granted = ContextCompat.checkSelfPermission(
                context,
                Manifest.permission.CAMERA,
            ) == PackageManager.PERMISSION_GRANTED
            if (granted) {
                launchCameraCapture()
            } else {
                cameraPermissionLauncher.launch(Manifest.permission.CAMERA)
            }
        }
    }

    val launchDocumentPicker: () -> Unit = remember(context) {
        {
            showMediaUploadDialog = false
            val req = pendingUploadRequest
            val mimeTypes = req?.resolvedDocumentMimeTypes ?: arrayOf("image/*", "application/pdf")
            val launched = runCatching {
                if (req?.allowMultiple == true) {
                    multiDocumentLauncher.launch(mimeTypes)
                } else {
                    singleDocumentLauncher.launch(mimeTypes)
                }
            }.isSuccess
            if (!launched) {
                deliverPickedUris(null)
                coroutineScope.launch {
                    snackbarHostState.showSnackbar(
                        context.getString(R.string.media_picker_open_failed)
                    )
                }
            }
        }
    }

    val notificationPermissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestPermission(),
    ) { granted ->
        viewModel.onPermissionResult(granted)
        if (granted && uiState.fcmToken.isNullOrBlank()) {
            viewModel.refreshFcmToken(force = true)
        }
    }

    var showContactPicker by remember { mutableStateOf(false) }
    var showContactPermissionDialog by remember { mutableStateOf(false) }
    var contactPermissionPermanentlyDenied by remember { mutableStateOf(false) }

    val contactPermissionLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.RequestPermission(),
    ) { granted ->
        if (granted) {
            showContactPermissionDialog = false
            contactPermissionPermanentlyDenied = false
            showContactPicker = true
        } else {
            val canAskAgain = ActivityCompat.shouldShowRequestPermissionRationale(
                activity,
                Manifest.permission.READ_CONTACTS,
            )
            contactPermissionPermanentlyDenied = !canAskAgain
            showContactPermissionDialog = true
        }
    }

    val openContactPickerWithPermission: () -> Unit = remember(context, activity) {
        {
            val granted = ContextCompat.checkSelfPermission(
                context,
                Manifest.permission.READ_CONTACTS,
            ) == PackageManager.PERMISSION_GRANTED
            if (granted) {
                showContactPicker = true
            } else {
                contactPermissionLauncher.launch(Manifest.permission.READ_CONTACTS)
            }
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

    var isPinBioPromptActive by remember { mutableStateOf(false) }
    var pinBioPromptShownForVisit by remember { mutableStateOf(false) }
    var pinBioForegroundTick by remember { mutableStateOf(0) }

    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            when (event) {
                Lifecycle.Event.ON_STOP -> {
                    isPinBioPromptActive = false
                    pinBioPromptShownForVisit = false
                    viewModel.onAppBackgrounded()
                }
                Lifecycle.Event.ON_START -> viewModel.onAppForegrounded()
                Lifecycle.Event.ON_RESUME -> {
                    viewModel.refreshEnvironmentStatus()
                    pinBioForegroundTick += 1
                }
                else -> Unit
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    LaunchedEffect(isSplashVisible) {
        viewModel.setSplashVisible(isSplashVisible)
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

    // Request notification permission on Android 13+ after splash finishes, unlocked, and past PIN verification
    var askedPermissionOnce by remember { mutableStateOf(false) }
    LaunchedEffect(isSplashVisible, uiState.isAppLocked, uiState.currentPageUrl) {
        if (
            !isSplashVisible &&
            !uiState.isAppLocked &&
            !PortalConfig.isPinVerifyUrl(uiState.currentPageUrl) &&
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

        val initialBioCaps = BiometricHelper.getCapabilities(activity)
        MubkJsBridge(
            packageName = context.packageName,
            deviceId = androidId,
            deviceName = deviceName,
            appVersion = BuildConfig.VERSION_NAME,
            isBiometricSupported = initialBioCaps.canAuthenticate,
            hasBiometricHardwareFlag = initialBioCaps.hasHardware,
            isBiometricEnrolledFlag = initialBioCaps.isEnrolled,
            biometricStatusCodeValue = initialBioCaps.statusCode,
            onRequestBiometricAuth = { callbackName ->
                activity.runOnUiThread {
                    isPinBioPromptActive = true
                    BiometricHelper.authenticate(
                        activity = activity,
                        negativeButtonText = activity.getString(R.string.biometric_prompt_web_negative),
                        onSuccess = {
                            isPinBioPromptActive = false
                            viewModel.unlockApp()
                            webViewRef?.let { wv ->
                                invokeBiometricJsCallback(wv, callbackName, true, "ok")
                            }
                        },
                        onError = { errorCode, message ->
                            isPinBioPromptActive = false
                            if (errorCode == BiometricPrompt.ERROR_NEGATIVE_BUTTON) {
                                webViewRef?.let { wv ->
                                    invokeBiometricJsCallback(wv, callbackName, false, "PIN_FALLBACK")
                                }
                                return@authenticate
                            }
                            if (errorCode == BiometricPrompt.ERROR_NO_BIOMETRICS) {
                                coroutineScope.launch {
                                    val result = snackbarHostState.showSnackbar(
                                        message = message,
                                        actionLabel = context.getString(R.string.biometric_action_settings),
                                    )
                                    if (result == SnackbarResult.ActionPerformed) {
                                        BiometricHelper.openEnrollSettings(context)
                                    }
                                }
                            }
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
            onOpenBiometricSettings = {
                activity.runOnUiThread {
                    BiometricHelper.openEnrollSettings(activity)
                }
            },
            onHapticFeedback = {
                activity.runOnUiThread {
                    webViewRef?.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                }
            },
            onHeaderInfoSynced = { brandTitle, avatarUrl, logoUrl, unreadCount ->
                activity.runOnUiThread {
                    viewModel.updatePortalHeader(brandTitle, avatarUrl, logoUrl, unreadCount)
                }
            },
            onHeaderAvatarCleared = {
                activity.runOnUiThread {
                    viewModel.clearHeaderAvatar()
                }
            },
            onRequestContactPicker = {
                activity.runOnUiThread {
                    openContactPickerWithPermission()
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
                onFileChooserRequested = { callback, params ->
                    pendingFileCallback?.onReceiveValue(null)
                    val request = WebFileUploadRequest.fromParams(params)
                    pendingFileCallback = callback
                    pendingUploadRequest = request
                    when {
                        request.captureEnabled && request.acceptsImages -> openCameraWithPermission()
                        request.acceptsImages -> showMediaUploadDialog = true
                        else -> launchDocumentPicker()
                    }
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

    // Keep JS bridge synced with biometric readiness, lock setting, and prompt count
    LaunchedEffect(
        uiState.isBiometricSupported,
        uiState.hasBiometricHardware,
        uiState.isBiometricEnrolled,
        uiState.biometricStatusCode,
        uiState.isBiometricLockEnabled,
        uiState.biometricPromptCount,
        webView,
    ) {
        jsBridge.isBiometricSupported = uiState.isBiometricSupported
        jsBridge.hasBiometricHardwareFlag = uiState.hasBiometricHardware
        jsBridge.isBiometricEnrolledFlag = uiState.isBiometricEnrolled
        jsBridge.biometricStatusCodeValue = uiState.biometricStatusCode
        jsBridge.isBiometricLockEnabledFlag = uiState.isBiometricLockEnabled
        jsBridge.biometricPromptCountValue = uiState.biometricPromptCount
        dispatchBiometricStatusToWebView(webView, jsBridge)
        dispatchPinPageBiometricBridge(webView, jsBridge)
    }

    // Auto-show native fingerprint prompt every time user enters, reloads, or returns to the PIN verification page
    LaunchedEffect(
        isSplashVisible,
        uiState.currentPageUrl,
        uiState.isLoadingPage,
        uiState.isBiometricSupported,
        uiState.isAppLocked,
        pinBioForegroundTick,
        webView,
    ) {
        val isPinPage = PortalConfig.isPinVerifyUrl(uiState.currentPageUrl)
        if (!isPinPage || uiState.isLoadingPage) {
            pinBioPromptShownForVisit = false
            return@LaunchedEffect
        }
        if (
            isSplashVisible ||
            uiState.isAppLocked ||
            !uiState.isBiometricSupported ||
            pinBioPromptShownForVisit ||
            isPinBioPromptActive
        ) {
            return@LaunchedEffect
        }
        if (!lifecycleOwner.lifecycle.currentState.isAtLeast(Lifecycle.State.RESUMED)) {
            return@LaunchedEffect
        }
        delay(300L)
        val liveUrl = webView.url ?: uiState.currentPageUrl
        if (
            !isSplashVisible &&
            !uiState.isAppLocked &&
            PortalConfig.isPinVerifyUrl(liveUrl) &&
            !pinBioPromptShownForVisit &&
            !isPinBioPromptActive &&
            lifecycleOwner.lifecycle.currentState.isAtLeast(Lifecycle.State.RESUMED) &&
            BiometricHelper.canAuthenticate(activity)
        ) {
            pinBioPromptShownForVisit = true
            jsBridge.isAllowedOrigin = PortalConfig.isExactPortalOrigin(liveUrl) &&
                !PortalConfig.isPaymentGatewayUrl(liveUrl)
            jsBridge.isBiometricSupported = true
            dispatchPinPageBiometricBridge(webView, jsBridge)
            triggerPinPageAutoBiometric(webView, jsBridge)
        }
    }

    // Keep JS bridge synced and push the single login FCM token ONCE per session
    LaunchedEffect(uiState.fcmToken, uiState.hasNotificationPermission, webView) {
        val latest = uiState.fcmToken.orEmpty()
        jsBridge.tokenSnapshot = latest
        jsBridge.hasNotificationPermission = uiState.hasNotificationPermission
        if (latest.isNotBlank() && uiState.hasNotificationPermission && jsBridge.lastSyncedFcmToken != latest) {
            dispatchFcmTokenToWebView(webView, jsBridge)
        }
    }

    // Open pending dashboard modal (notices or levels) after arriving back on /user/dashboard
    LaunchedEffect(uiState.currentPageUrl, uiState.isLoadingPage, uiState.headerState.pendingDashboardModal, webView) {
        val modalKey = uiState.headerState.pendingDashboardModal ?: return@LaunchedEffect
        if (!uiState.isLoadingPage && PortalConfig.isDashboardUiInjectionAllowed(uiState.currentPageUrl)) {
            viewModel.consumePendingDashboardModal()
            val jsCall = if (modalKey == "levels") {
                "if (typeof openLevelsModal === 'function') openLevelsModal();"
            } else {
                "if (typeof openNotifModal === 'function') openNotifModal();"
            }
            webView.postDelayed({
                runCatching { webView.evaluateJavascript(jsCall, null) }
            }, 350L)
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

    // Reload portal immediately when user taps the rotating refresh icon on the splash screen
    LaunchedEffect(splashRefreshCount) {
        if (splashRefreshCount > 0) {
            viewModel.clearPageError()
            webView.reload()
        }
    }

    // Auto-reload cleanly and notify user when internet connection comes back (never auto-reload payment/callback pages)
    LaunchedEffect(isOnline, isSplashVisible) {
        if (!isOnline) {
            wasOffline = true
        } else if (wasOffline) {
            wasOffline = false
            viewModel.clearPageError()
            val activeUrl = webView.url ?: uiState.currentPageUrl
            if (!PortalConfig.isPaymentGatewayUrl(activeUrl)) {
                webView.reload()
            }
            if (!isSplashVisible) {
                snackbarHostState.showSnackbar(
                    context.getString(R.string.online_restored_text)
                )
            }
        }
    }

    Box(modifier = Modifier.fillMaxSize()) {
        Scaffold(
            modifier = Modifier.fillMaxSize(),
            contentWindowInsets = WindowInsets.safeDrawing,
            containerColor = Color.White,
            snackbarHost = {
                SnackbarHost(hostState = snackbarHostState) { data ->
                    Snackbar(
                        snackbarData = data,
                        shape = RoundedCornerShape(14.dp),
                        containerColor = Color(0xFF0F172A),
                        contentColor = Color.White,
                        actionColor = Color(0xFF60A5FA),
                        modifier = Modifier.padding(horizontal = 8.dp),
                    )
                }
            },
        ) { innerPadding ->
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .padding(innerPadding),
            ) {
                PortalScreen(
                    uiState = uiState,
                    webView = webView,
                    onReloadClick = {
                        viewModel.clearPageError()
                        webView.reload()
                    },
                    onHeaderProfileClick = {
                        webView.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                        val profileUrl = "https://${PortalConfig.ALLOWED_HOST}/user/profile"
                        if (!uiState.currentPageUrl.contains("/user/profile")) {
                            webView.loadUrl(profileUrl)
                        }
                    },
                    onHeaderHomeClick = {
                        webView.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                        val dashUrl = "https://${PortalConfig.ALLOWED_HOST}/user/dashboard"
                        if (!PortalConfig.isDashboardUiInjectionAllowed(uiState.currentPageUrl)) {
                            webView.loadUrl(dashUrl)
                        }
                    },
                    onHeaderNotifClick = {
                        webView.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                        if (PortalConfig.isDashboardUiInjectionAllowed(uiState.currentPageUrl)) {
                            runCatching {
                                webView.evaluateJavascript(
                                    "if (typeof openNotifModal === 'function') openNotifModal();",
                                    null,
                                )
                            }
                        } else {
                            viewModel.requestDashboardModal("notices")
                            webView.loadUrl("https://${PortalConfig.ALLOWED_HOST}/user/dashboard")
                        }
                    },
                    onHeaderLogoClick = {
                        webView.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                        if (PortalConfig.isDashboardUiInjectionAllowed(uiState.currentPageUrl)) {
                            runCatching {
                                webView.evaluateJavascript(
                                    "if (typeof openLevelsModal === 'function') openLevelsModal();",
                                    null,
                                )
                            }
                        } else {
                            viewModel.requestDashboardModal("levels")
                            webView.loadUrl("https://${PortalConfig.ALLOWED_HOST}/user/dashboard")
                        }
                    },
                )

                AnimatedVisibility(
                    visible = !isOnline && !isSplashVisible && !uiState.isAppLocked,
                    enter = slideInVertically(initialOffsetY = { -it }) + fadeIn(),
                    exit = slideOutVertically(targetOffsetY = { -it }) + fadeOut(),
                    modifier = Modifier
                        .align(Alignment.TopCenter)
                        .padding(top = 12.dp, start = 16.dp, end = 16.dp),
                ) {
                    Surface(
                        shape = RoundedCornerShape(999.dp),
                        color = Color(0xFF991B1B),
                        contentColor = Color.White,
                        shadowElevation = 8.dp,
                        border = BorderStroke(1.dp, Color(0xFFFCA5A5).copy(alpha = 0.35f)),
                        modifier = Modifier.testTag("offline_status_banner"),
                    ) {
                        Row(
                            modifier = Modifier.padding(horizontal = 16.dp, vertical = 9.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Icon(
                                imageVector = Icons.Filled.WifiOff,
                                contentDescription = null,
                                modifier = Modifier.size(16.dp),
                            )
                            Spacer(modifier = Modifier.width(8.dp))
                            Text(
                                text = stringResource(R.string.offline_banner_text),
                                style = MaterialTheme.typography.labelMedium.copy(
                                    fontWeight = FontWeight.SemiBold,
                                ),
                            )
                        }
                    }
                }
            }
        }

        AnimatedVisibility(
            visible = uiState.isAppLocked,
            enter = fadeIn(animationSpec = tween(durationMillis = 220)),
            exit = fadeOut(animationSpec = tween(durationMillis = 260)),
        ) {
            BiometricLockScreen(
                errorMessage = uiState.biometricError,
                onUnlockClick = triggerBiometricUnlock,
                onUsePasswordClick = { viewModel.usePasswordFallback() },
                showOpenSettingsButton = uiState.hasBiometricHardware && !uiState.isBiometricEnrolled,
                onOpenSettingsClick = { BiometricHelper.openEnrollSettings(context) },
            )
        }
    }

    // Post-dashboard prompt (max 3 logins unless enabled earlier) for dual Fingerprint + PIN login
    if (uiState.showEnableBiometricDialog && !uiState.isAppLocked && !isSplashVisible && uiState.isBiometricSupported) {
        BiometricEnableDialog(
            promptAttempt = uiState.biometricPromptCount,
            maxPromptAttempts = PortalConfig.MAX_BIOMETRIC_PROMPT_COUNT,
            onEnableClick = {
                viewModel.dismissEnableBiometricDialog()
                BiometricHelper.authenticate(
                    activity = activity,
                    onSuccess = {
                        viewModel.enableBiometricLock()
                        webViewRef?.let { wv ->
                            registerNativeBiometricWithPortal(wv, jsBridge)
                        }
                        coroutineScope.launch {
                            snackbarHostState.showSnackbar(
                                context.getString(R.string.biometric_msg_enabled)
                            )
                        }
                    },
                    onError = { errorCode, _ ->
                        if (errorCode != BiometricPrompt.ERROR_USER_CANCELED) {
                            coroutineScope.launch {
                                snackbarHostState.showSnackbar(
                                    context.getString(R.string.biometric_msg_enable_cancelled)
                                )
                            }
                        }
                    },
                )
            },
            onDismissClick = { viewModel.dismissEnableBiometricDialog() },
        )
    }

    // Native saved-contacts picker for Flexiload / Topup
    if (showContactPicker) {
        ContactPickerDialog(
            onDismiss = { showContactPicker = false },
            onContactSelected = { contact ->
                showContactPicker = false
                webViewRef?.let { wv ->
                    dispatchPickedContactToWebView(wv, contact.dialNumber, contact.name)
                }
            },
        )
    }

    if (showContactPermissionDialog) {
        ContactPermissionRationaleDialog(
            permanentlyDenied = contactPermissionPermanentlyDenied,
            onRetryPermission = {
                showContactPermissionDialog = false
                contactPermissionLauncher.launch(Manifest.permission.READ_CONTACTS)
            },
            onOpenSettings = {
                showContactPermissionDialog = false
                runCatching {
                    val intent = Intent(
                        Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                        Uri.fromParts("package", context.packageName, null),
                    )
                    context.startActivity(intent)
                }
            },
            onDismiss = { showContactPermissionDialog = false },
        )
    }

    if (showMediaUploadDialog) {
        MediaUploadSourceDialog(
            showFileOption = pendingUploadRequest?.acceptsNonImageFiles == true,
            onPickGallery = launchGalleryPicker,
            onTakePhoto = openCameraWithPermission,
            onBrowseFiles = launchDocumentPicker,
            onDismiss = {
                showMediaUploadDialog = false
                deliverPickedUris(null)
            },
        )
    }

    if (showCameraPermissionDialog) {
        CameraPermissionRationaleDialog(
            permanentlyDenied = cameraPermissionPermanentlyDenied,
            onRetryPermission = {
                showCameraPermissionDialog = false
                cameraPermissionLauncher.launch(Manifest.permission.CAMERA)
            },
            onOpenSettings = {
                showCameraPermissionDialog = false
                runCatching {
                    val intent = Intent(
                        Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                        Uri.fromParts("package", context.packageName, null),
                    )
                    context.startActivity(intent)
                }
                deliverPickedUris(null)
            },
            onUseGallery = launchGalleryPicker,
            onDismiss = {
                showCameraPermissionDialog = false
                deliverPickedUris(null)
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
