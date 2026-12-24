package com.example

import android.Manifest
import android.content.ActivityNotFoundException
import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.Settings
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
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.navigationBars
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawing
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Language
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material.icons.filled.Settings
import androidx.compose.material.icons.outlined.Language
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.Settings
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationRail
import androidx.compose.material3.NavigationRailItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Text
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
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.data.MainTab
import com.example.data.PortalConfig
import com.example.ui.PortalViewModel
import com.example.ui.screens.AlertsScreen
import com.example.ui.screens.MubkJsBridge
import com.example.ui.screens.PortalScreen
import com.example.ui.screens.SetupScreen
import com.example.ui.screens.SplashScreen
import com.example.ui.screens.createConfiguredWebView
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
                    MubkPortalApp(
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

@Composable
private fun MubkPortalApp(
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
    }

    // Re-check permission & FCM status whenever the user returns from system settings
    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_RESUME) {
                viewModel.refreshEnvironmentStatus()
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    // Prompt once on Android 13+ after splash fades out so the dialog never covers the splash screen
    var askedPermissionOnce by remember { mutableStateOf(false) }
    LaunchedEffect(isSplashVisible) {
        if (!isSplashVisible && !askedPermissionOnce && Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU && !uiState.hasNotificationPermission) {
            askedPermissionOnce = true
            notificationPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    val jsBridge = remember(context.packageName) {
        MubkJsBridge(packageName = context.packageName)
    }

    LaunchedEffect(uiState.fcmToken) {
        jsBridge.tokenSnapshot = uiState.fcmToken.orEmpty()
    }

    val webView = remember(context) {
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
            )
            wv.loadUrl(uiState.startPage.url)
        }
    }

    DisposableEffect(webView) {
        onDispose {
            pendingFileCallback?.onReceiveValue(null)
            pendingFileCallback = null
            webView.stopLoading()
            webView.destroy()
        }
    }

    LaunchedEffect(uiState.pendingWebUrl) {
        val nextUrl = uiState.pendingWebUrl ?: return@LaunchedEffect
        if (PortalConfig.isTrustedPortalUrl(nextUrl)) {
            viewModel.clearPageError()
            webView.loadUrl(nextUrl)
        }
        viewModel.consumePendingWebUrl()
    }

    // Back handling: secondary tabs return to Portal; Portal navigates WebView history first
    BackHandler(enabled = uiState.activeTab != MainTab.PORTAL) {
        viewModel.selectTab(MainTab.PORTAL)
    }
    BackHandler(enabled = uiState.activeTab == MainTab.PORTAL && uiState.canGoBack) {
        webView.goBack()
        viewModel.onNavStateChanged(webView.canGoBack(), webView.canGoForward())
    }

    val sendTestAction: () -> Unit = {
        if (!uiState.hasNotificationPermission && Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            notificationPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
            coroutineScope.launch {
                snackbarHostState.showSnackbar(context.getString(R.string.msg_permission_needed))
            }
        } else {
            val sent = viewModel.sendTestNotification()
            coroutineScope.launch {
                snackbarHostState.showSnackbar(
                    context.getString(
                        if (sent) R.string.msg_test_sent else R.string.msg_permission_needed
                    )
                )
            }
        }
    }

    val copyAction: (String) -> Unit = { value ->
        val clipboard = context.getSystemService(ClipboardManager::class.java)
        clipboard?.setPrimaryClip(ClipData.newPlainText("mubk_portal", value))
        coroutineScope.launch {
            snackbarHostState.showSnackbar(context.getString(R.string.msg_copied))
        }
    }

    val openNotificationSettingsAction: () -> Unit = {
        val intent = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).apply {
                putExtra(Settings.EXTRA_APP_PACKAGE, context.packageName)
            }
        } else {
            Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS).apply {
                data = Uri.fromParts("package", context.packageName, null)
            }
        }
        try {
            context.startActivity(intent)
        } catch (_: ActivityNotFoundException) {
            coroutineScope.launch {
                snackbarHostState.showSnackbar(context.getString(R.string.msg_external_app_missing))
            }
        }
    }

    BoxWithConstraints(modifier = Modifier.fillMaxSize()) {
        val useRail = maxWidth >= 600.dp

        Scaffold(
            modifier = Modifier.fillMaxSize(),
            contentWindowInsets = WindowInsets.safeDrawing,
            snackbarHost = { SnackbarHost(hostState = snackbarHostState) },
            bottomBar = {
                if (!useRail) {
                    PortalBottomBar(
                        activeTab = uiState.activeTab,
                        unreadCount = uiState.unreadAlertCount,
                        onSelectTab = viewModel::selectTab,
                    )
                }
            },
        ) { innerPadding ->
            Row(
                modifier = Modifier
                    .fillMaxSize()
                    .padding(innerPadding),
            ) {
                if (useRail) {
                    PortalNavRail(
                        activeTab = uiState.activeTab,
                        unreadCount = uiState.unreadAlertCount,
                        onSelectTab = viewModel::selectTab,
                    )
                }

                Box(modifier = Modifier.weight(1f).fillMaxHeight()) {
                    // Keep PortalScreen mounted so logged-in WebView state persists seamlessly across tab switches
                    PortalScreen(
                        uiState = uiState,
                        webView = webView,
                        onBackClick = {
                            if (webView.canGoBack()) {
                                webView.goBack()
                                viewModel.onNavStateChanged(webView.canGoBack(), webView.canGoForward())
                            }
                        },
                        onForwardClick = {
                            if (webView.canGoForward()) {
                                webView.goForward()
                                viewModel.onNavStateChanged(webView.canGoBack(), webView.canGoForward())
                            }
                        },
                        onReloadClick = {
                            viewModel.clearPageError()
                            webView.reload()
                        },
                        onHomeClick = {
                            viewModel.clearPageError()
                            webView.loadUrl(uiState.startPage.url)
                        },
                        onOpenInBrowserClick = {
                            openExternalUri(context, Uri.parse(uiState.currentPageUrl)) {
                                coroutineScope.launch {
                                    snackbarHostState.showSnackbar(
                                        context.getString(R.string.msg_external_app_missing)
                                    )
                                }
                            }
                        },
                        onOpenSetupClick = { viewModel.selectTab(MainTab.SETUP) },
                    )

                    if (uiState.activeTab == MainTab.ALERTS) {
                        AlertsScreen(
                            alerts = uiState.alerts,
                            unreadCount = uiState.unreadAlertCount,
                            onSendTestClick = sendTestAction,
                            onAlertClick = viewModel::openAlertInPortal,
                            onDeleteAlert = viewModel::deleteAlert,
                            onMarkAllRead = viewModel::markAllAlertsRead,
                            onClearAll = viewModel::clearAlerts,
                            modifier = Modifier
                                .fillMaxSize()
                                .background(MaterialTheme.colorScheme.background),
                        )
                    }

                    if (uiState.activeTab == MainTab.SETUP) {
                        SetupScreen(
                            uiState = uiState,
                            onRequestPermission = {
                                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                                    notificationPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
                                } else {
                                    openNotificationSettingsAction()
                                }
                            },
                            onOpenSystemSettings = openNotificationSettingsAction,
                            onRefreshToken = viewModel::refreshFcmToken,
                            onSendTestClick = sendTestAction,
                            onCopyText = copyAction,
                            onOpenFirebaseConsole = {
                                openExternalUri(context, Uri.parse(PortalConfig.FIREBASE_CONSOLE_URL)) {
                                    coroutineScope.launch {
                                        snackbarHostState.showSnackbar(
                                            context.getString(R.string.msg_external_app_missing)
                                        )
                                    }
                                }
                            },
                            onStartPageChanged = viewModel::setStartPage,
                            modifier = Modifier
                                .fillMaxSize()
                                .background(MaterialTheme.colorScheme.background),
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun PortalBottomBar(
    activeTab: MainTab,
    unreadCount: Int,
    onSelectTab: (MainTab) -> Unit,
) {
    NavigationBar(
        containerColor = MaterialTheme.colorScheme.surfaceContainerLowest,
        tonalElevation = 2.dp,
        windowInsets = WindowInsets.navigationBars,
    ) {
        NavigationBarItem(
            selected = activeTab == MainTab.PORTAL,
            onClick = { onSelectTab(MainTab.PORTAL) },
            icon = {
                Icon(
                    imageVector = if (activeTab == MainTab.PORTAL) Icons.Filled.Language else Icons.Outlined.Language,
                    contentDescription = stringResource(R.string.nav_portal),
                )
            },
            label = { Text(text = stringResource(R.string.nav_portal)) },
            modifier = Modifier.testTag("nav_portal_tab"),
        )
        NavigationBarItem(
            selected = activeTab == MainTab.ALERTS,
            onClick = { onSelectTab(MainTab.ALERTS) },
            icon = {
                BadgedBox(
                    badge = {
                        if (unreadCount > 0) {
                            Badge {
                                Text(text = if (unreadCount > 9) "9+" else unreadCount.toString())
                            }
                        }
                    },
                ) {
                    Icon(
                        imageVector = if (activeTab == MainTab.ALERTS) Icons.Filled.Notifications else Icons.Outlined.Notifications,
                        contentDescription = stringResource(R.string.nav_alerts),
                    )
                }
            },
            label = { Text(text = stringResource(R.string.nav_alerts)) },
            modifier = Modifier.testTag("nav_alerts_tab"),
        )
        NavigationBarItem(
            selected = activeTab == MainTab.SETUP,
            onClick = { onSelectTab(MainTab.SETUP) },
            icon = {
                Icon(
                    imageVector = if (activeTab == MainTab.SETUP) Icons.Filled.Settings else Icons.Outlined.Settings,
                    contentDescription = stringResource(R.string.nav_setup),
                )
            },
            label = { Text(text = stringResource(R.string.nav_setup)) },
            modifier = Modifier.testTag("nav_setup_tab"),
        )
    }
}

@Composable
private fun PortalNavRail(
    activeTab: MainTab,
    unreadCount: Int,
    onSelectTab: (MainTab) -> Unit,
) {
    NavigationRail(
        containerColor = MaterialTheme.colorScheme.surfaceContainerLowest,
        modifier = Modifier
            .fillMaxHeight()
            .windowInsetsPadding(WindowInsets.navigationBars),
    ) {
        NavigationRailItem(
            selected = activeTab == MainTab.PORTAL,
            onClick = { onSelectTab(MainTab.PORTAL) },
            icon = {
                Icon(
                    imageVector = if (activeTab == MainTab.PORTAL) Icons.Filled.Language else Icons.Outlined.Language,
                    contentDescription = stringResource(R.string.nav_portal),
                )
            },
            label = { Text(text = stringResource(R.string.nav_portal)) },
            modifier = Modifier.testTag("nav_portal_rail"),
        )
        NavigationRailItem(
            selected = activeTab == MainTab.ALERTS,
            onClick = { onSelectTab(MainTab.ALERTS) },
            icon = {
                BadgedBox(
                    badge = {
                        if (unreadCount > 0) {
                            Badge {
                                Text(text = if (unreadCount > 9) "9+" else unreadCount.toString())
                            }
                        }
                    },
                ) {
                    Icon(
                        imageVector = if (activeTab == MainTab.ALERTS) Icons.Filled.Notifications else Icons.Outlined.Notifications,
                        contentDescription = stringResource(R.string.nav_alerts),
                    )
                }
            },
            label = { Text(text = stringResource(R.string.nav_alerts)) },
            modifier = Modifier.testTag("nav_alerts_rail"),
        )
        NavigationRailItem(
            selected = activeTab == MainTab.SETUP,
            onClick = { onSelectTab(MainTab.SETUP) },
            icon = {
                Icon(
                    imageVector = if (activeTab == MainTab.SETUP) Icons.Filled.Settings else Icons.Outlined.Settings,
                    contentDescription = stringResource(R.string.nav_setup),
                )
            },
            label = { Text(text = stringResource(R.string.nav_setup)) },
            modifier = Modifier.testTag("nav_setup_rail"),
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
