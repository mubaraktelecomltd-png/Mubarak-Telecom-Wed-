package com.example

import android.app.Application
import com.example.data.PortalStore
import com.example.notifications.NotificationHelper

class MubkApplication : Application() {

    lateinit var portalStore: PortalStore
        private set

    override fun onCreate() {
        super.onCreate()
        portalStore = PortalStore(applicationContext)
        NotificationHelper.ensureNotificationChannel(applicationContext)
    }
}
