package com.example.notifications

import android.util.Log
import com.example.R
import com.example.data.PortalConfig
import com.example.data.PortalStore
import com.example.data.PushAlertItem
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.launch
import java.util.UUID

class MubkMessagingService : FirebaseMessagingService() {

    private val serviceScope = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    override fun onNewToken(token: String) {
        super.onNewToken(token)
        Log.i(TAG, "FCM token refreshed")
        val store = PortalStore(applicationContext)
        serviceScope.launch {
            store.saveFcmToken(token)
        }
    }

    override fun onMessageReceived(message: RemoteMessage) {
        super.onMessageReceived(message)
        val title = message.notification?.title
            ?: message.data["title"]
            ?: getString(R.string.app_name)
        val body = message.notification?.body
            ?: message.data["body"]
            ?: message.data["message"]
            ?: ""
        if (body.isBlank()) return

        val rawUrl = message.data["url"] ?: message.data["link"]
        val safeUrl = PortalConfig.resolveTrustedUrlOrDefault(rawUrl)
        val alertId = message.messageId ?: UUID.randomUUID().toString()

        val alert = PushAlertItem(
            id = alertId,
            title = title,
            body = body,
            targetUrl = safeUrl,
            timestampMillis = System.currentTimeMillis(),
            isRead = false,
            isTest = false,
        )

        val store = PortalStore(applicationContext)
        serviceScope.launch {
            store.addAlert(alert)
        }

        NotificationHelper.showNotification(
            context = applicationContext,
            notificationId = alertId.hashCode(),
            title = title,
            body = body,
            targetUrl = safeUrl,
        )
    }

    override fun onDestroy() {
        super.onDestroy()
        serviceScope.cancel()
    }

    companion object {
        private const val TAG = "MubkMessagingService"
    }
}
