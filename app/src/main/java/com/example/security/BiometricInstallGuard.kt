package com.example.security

import android.content.Context
import java.io.File
import java.util.UUID

/**
 * Keeps biometric enablement and the 3-login prompt counter strictly bound to
 * the current app installation using Android's noBackupFilesDir.
 *
 * Some OEM cloud backups can restore DataStore files even when XML backup rules
 * exclude them; noBackupFilesDir is never backed up and is wiped on uninstall,
 * guaranteeing that reinstalling the app always starts with fresh biometric setup.
 */
object BiometricInstallGuard {

    private const val MARKER_FILE_NAME = "mubk_biometric_install.id"

    fun ensureInstallMarker(context: Context): Boolean {
        return runCatching {
            val dir = context.noBackupFilesDir ?: return true
            val marker = File(dir, MARKER_FILE_NAME)
            if (marker.exists() && marker.length() > 0L) {
                true
            } else {
                dir.mkdirs()
                marker.writeText(UUID.randomUUID().toString())
                false
            }
        }.getOrDefault(true)
    }

    fun hasInstallMarker(context: Context): Boolean {
        return runCatching {
            val dir = context.noBackupFilesDir ?: return true
            val marker = File(dir, MARKER_FILE_NAME)
            marker.exists() && marker.length() > 0L
        }.getOrDefault(true)
    }

    fun touchInstallMarker(context: Context) {
        runCatching {
            val dir = context.noBackupFilesDir ?: return
            dir.mkdirs()
            val marker = File(dir, MARKER_FILE_NAME)
            if (!marker.exists() || marker.length() == 0L) {
                marker.writeText(UUID.randomUUID().toString())
            }
        }
    }
}
