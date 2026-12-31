package com.example.notifications

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.util.Log
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.example.MainActivity
import com.example.R
import com.example.data.FcmConfigStatus
import com.example.data.MainTab
import com.example.data.PortalConfig
import com.google.firebase.FirebaseApp
import com.google.firebase.messaging.FirebaseMessaging
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlin.coroutines.resume

object NotificationHelper {
    private const val TAG = "NotificationHelper"

    fun ensureNotificationChannel(context: Context) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val manager = context.getSystemService(NotificationManager::class.java) ?: return
            val channelName = context.getString(R.string.default_notification_channel_name)
            val channelDesc = context.getString(R.string.default_notification_channel_desc)

            val primaryChannel = NotificationChannel(
                PortalConfig.NOTIFICATION_CHANNEL_ID,
                channelName,
                NotificationManager.IMPORTANCE_HIGH,
            ).apply {
                description = channelDesc
                enableVibration(true)
                setShowBadge(true)
            }

            // Matches 'channel_id' => 'default' sent by Laravel NotificationService
            val laravelDefaultChannel = NotificationChannel(
                "default",
                channelName,
                NotificationManager.IMPORTANCE_HIGH,
            ).apply {
                description = channelDesc
                enableVibration(true)
                setShowBadge(true)
            }

            manager.createNotificationChannel(primaryChannel)
            manager.createNotificationChannel(laravelDefaultChannel)
        }
    }

    fun hasNotificationPermission(context: Context): Boolean {
        val systemAllowed = NotificationManagerCompat.from(context).areNotificationsEnabled()
        if (!systemAllowed) return false
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            ContextCompat.checkSelfPermission(
                context,
                Manifest.permission.POST_NOTIFICATIONS,
            ) == PackageManager.PERMISSION_GRANTED
        } else {
            true
        }
    }

    fun getFcmConfigStatus(context: Context): FcmConfigStatus {
        return try {
            val hasApps = FirebaseApp.getApps(context).isNotEmpty()
            if (hasApps) {
                FcmConfigStatus.CONFIGURED
            } else {
                val initialized = FirebaseApp.initializeApp(context)
                if (initialized != null) FcmConfigStatus.CONFIGURED else FcmConfigStatus.PENDING_CONFIG
            }
        } catch (e: Throwable) {
            Log.w(TAG, "Firebase not configured yet: ${e.message}")
            FcmConfigStatus.PENDING_CONFIG
        }
    }

    suspend fun fetchFcmTokenIfConfigured(context: Context): String? {
        if (getFcmConfigStatus(context) != FcmConfigStatus.CONFIGURED) {
            return null
        }
        return suspendCancellableCoroutine { continuation ->
            try {
                val messaging = FirebaseMessaging.getInstance()
                messaging.subscribeToTopic(PortalConfig.DEFAULT_FCM_TOPIC)
                messaging.token
                    .addOnSuccessListener { token ->
                        if (continuation.isActive) {
                            continuation.resume(token?.takeIf { it.isNotBlank() })
                        }
                    }
                    .addOnFailureListener { err ->
                        Log.w(TAG, "Failed to retrieve FCM token", err)
                        if (continuation.isActive) {
                            continuation.resume(null)
                        }
                    }
            } catch (e: Throwable) {
                Log.w(TAG, "FirebaseMessaging unavailable", e)
                if (continuation.isActive) {
                    continuation.resume(null)
                }
            }
        }
    }

    fun showNotification(
        context: Context,
        notificationId: Int,
        title: String,
        body: String,
        targetUrl: String,
    ): Boolean {
        if (!hasNotificationPermission(context)) {
            return false
        }
        ensureNotificationChannel(context)

        val safeUrl = PortalConfig.resolveTrustedUrlOrDefault(targetUrl)
        val openIntent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP
            putExtra(PortalConfig.EXTRA_TARGET_URL, safeUrl)
            putExtra(PortalConfig.EXTRA_OPEN_TAB, MainTab.PORTAL.routeKey)
        }
        val pendingIntent = PendingIntent.getActivity(
            context,
            notificationId,
            openIntent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )

        val notification = NotificationCompat.Builder(context, PortalConfig.NOTIFICATION_CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_stat_notification)
            .setColor(ContextCompat.getColor(context, R.color.brand_emerald))
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(body))
            .setWhen(System.currentTimeMillis())
            .setShowWhen(true)
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setAutoCancel(true)
            .setContentIntent(pendingIntent)
            .build()

        return try {
            NotificationManagerCompat.from(context).notify(notificationId, notification)
            true
        } catch (e: SecurityException) {
            Log.w(TAG, "Notification permission revoked before posting", e)
            false
        }
    }
}
