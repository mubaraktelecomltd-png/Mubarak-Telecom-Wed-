package com.example.data

import android.content.Context
import androidx.datastore.core.DataStore
import androidx.datastore.preferences.core.Preferences
import androidx.datastore.preferences.core.booleanPreferencesKey
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.intPreferencesKey
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.map
import org.json.JSONArray
import org.json.JSONObject

private val Context.portalDataStore: DataStore<Preferences> by preferencesDataStore(
    name = "mubk_portal_prefs"
)

class PortalStore(private val context: Context) {

    private val fcmTokenKey = stringPreferencesKey("fcm_token")
    private val startPageKey = stringPreferencesKey("start_page")
    private val alertsJsonKey = stringPreferencesKey("alerts_json")
    private val biometricLockEnabledKey = booleanPreferencesKey("biometric_lock_enabled")
    private val biometricPromptShownKey = booleanPreferencesKey("biometric_prompt_shown")
    private val biometricPromptCountKey = intPreferencesKey("biometric_prompt_count")
    private val siteBrandTitleKey = stringPreferencesKey("site_brand_title")
    private val siteLogoUrlKey = stringPreferencesKey("site_logo_url")
    private val userAvatarUrlKey = stringPreferencesKey("user_avatar_url")

    val fcmTokenFlow: Flow<String?> = context.portalDataStore.data.map { prefs ->
        prefs[fcmTokenKey]?.takeIf { it.isNotBlank() }
    }

    val siteBrandTitleFlow: Flow<String?> = context.portalDataStore.data.map { prefs ->
        prefs[siteBrandTitleKey]
            ?.trim()
            ?.takeIf { it.isNotBlank() && !isFallbackSiteName(it) }
    }

    private fun isFallbackSiteName(name: String): Boolean {
        return name.trim().lowercase() in setOf(
            "telecom server pro",
            "laravel",
            "dashboard",
            "home",
            "drive",
            "drive offer",
            "drive offers",
            "drive pack",
            "drive packs",
            "ড্রাইভ অফার",
            "ড্রাইভ প্যাক",
            "ড্রাইভ",
        )
    }

    val siteLogoUrlFlow: Flow<String?> = context.portalDataStore.data.map { prefs ->
        prefs[siteLogoUrlKey]?.takeIf { it.isNotBlank() }
    }

    val userAvatarUrlFlow: Flow<String?> = context.portalDataStore.data.map { prefs ->
        prefs[userAvatarUrlKey]
            ?.trim()
            ?.takeIf { it.startsWith("https://") && it.length <= 512 }
    }

    val startPageFlow: Flow<StartPageOption> = context.portalDataStore.data.map { prefs ->
        StartPageOption.fromKey(prefs[startPageKey])
    }

    val alertsFlow: Flow<List<PushAlertItem>> = context.portalDataStore.data.map { prefs ->
        decodeAlerts(prefs[alertsJsonKey])
    }

    val biometricPrefsFlow: Flow<BiometricPrefs> = context.portalDataStore.data.map { prefs ->
        BiometricPrefs(
            isEnabled = prefs[biometricLockEnabledKey] ?: false,
            promptShownCount = (prefs[biometricPromptCountKey] ?: 0)
                .coerceIn(0, PortalConfig.MAX_BIOMETRIC_PROMPT_COUNT),
            legacyPromptShown = prefs[biometricPromptShownKey] ?: false,
        )
    }

    val biometricLockEnabledFlow: Flow<Boolean> = context.portalDataStore.data.map { prefs ->
        prefs[biometricLockEnabledKey] ?: false
    }

    val biometricPromptShownFlow: Flow<Boolean> = context.portalDataStore.data.map { prefs ->
        prefs[biometricPromptShownKey] ?: false
    }

    suspend fun saveFcmToken(token: String) {
        if (token.isBlank()) return
        context.portalDataStore.edit { prefs ->
            prefs[fcmTokenKey] = token.trim()
        }
    }

    suspend fun saveSiteBrandTitle(title: String) {
        val clean = title.trim().take(48)
        if (clean.isBlank() || isFallbackSiteName(clean)) return
        context.portalDataStore.edit { prefs ->
            if (prefs[siteBrandTitleKey] != clean) {
                prefs[siteBrandTitleKey] = clean
            }
        }
    }

    suspend fun saveSiteLogoUrl(url: String) {
        val clean = url.trim().takeIf { it.startsWith("https://") && it.length <= 512 } ?: return
        context.portalDataStore.edit { prefs ->
            if (prefs[siteLogoUrlKey] != clean) {
                prefs[siteLogoUrlKey] = clean
            }
        }
    }

    suspend fun saveUserAvatarUrl(url: String) {
        val clean = url.trim().takeIf { it.startsWith("https://") && it.length <= 512 } ?: return
        context.portalDataStore.edit { prefs ->
            if (prefs[userAvatarUrlKey] != clean) {
                prefs[userAvatarUrlKey] = clean
            }
        }
    }

    suspend fun clearUserAvatarUrl() {
        context.portalDataStore.edit { prefs ->
            prefs.remove(userAvatarUrlKey)
        }
    }

    suspend fun setStartPage(option: StartPageOption) {
        context.portalDataStore.edit { prefs ->
            prefs[startPageKey] = option.key
        }
    }

    suspend fun setBiometricLockEnabled(enabled: Boolean) {
        context.portalDataStore.edit { prefs ->
            prefs[biometricLockEnabledKey] = enabled
        }
    }

    suspend fun markBiometricEnabledAndComplete() {
        context.portalDataStore.edit { prefs ->
            prefs[biometricLockEnabledKey] = true
            prefs[biometricPromptShownKey] = true
        }
    }

    suspend fun incrementBiometricPromptCount(): Int {
        var updated = 0
        context.portalDataStore.edit { prefs ->
            val current = prefs[biometricPromptCountKey] ?: 0
            updated = (current + 1).coerceAtMost(PortalConfig.MAX_BIOMETRIC_PROMPT_COUNT)
            prefs[biometricPromptCountKey] = updated
            if (updated >= PortalConfig.MAX_BIOMETRIC_PROMPT_COUNT) {
                prefs[biometricPromptShownKey] = true
            }
        }
        return updated
    }

    suspend fun setBiometricPromptShown(shown: Boolean) {
        context.portalDataStore.edit { prefs ->
            prefs[biometricPromptShownKey] = shown
        }
    }

    suspend fun resetBiometricForFreshInstall() {
        context.portalDataStore.edit { prefs ->
            prefs[biometricLockEnabledKey] = false
            prefs[biometricPromptCountKey] = 0
            prefs[biometricPromptShownKey] = false
        }
    }

    suspend fun addAlert(item: PushAlertItem) {
        context.portalDataStore.edit { prefs ->
            val current = decodeAlerts(prefs[alertsJsonKey]).toMutableList()
            current.removeAll { it.id == item.id }
            current.add(0, item)
            val trimmed = current.take(PortalConfig.MAX_STORED_ALERTS)
            prefs[alertsJsonKey] = encodeAlerts(trimmed)
        }
    }

    suspend fun markAlertRead(id: String) {
        context.portalDataStore.edit { prefs ->
            val updated = decodeAlerts(prefs[alertsJsonKey]).map { alert ->
                if (alert.id == id) alert.copy(isRead = true) else alert
            }
            prefs[alertsJsonKey] = encodeAlerts(updated)
        }
    }

    suspend fun markAllAlertsRead() {
        context.portalDataStore.edit { prefs ->
            val updated = decodeAlerts(prefs[alertsJsonKey]).map { it.copy(isRead = true) }
            prefs[alertsJsonKey] = encodeAlerts(updated)
        }
    }

    suspend fun deleteAlert(id: String) {
        context.portalDataStore.edit { prefs ->
            val updated = decodeAlerts(prefs[alertsJsonKey]).filterNot { it.id == id }
            prefs[alertsJsonKey] = encodeAlerts(updated)
        }
    }

    suspend fun clearAlerts() {
        context.portalDataStore.edit { prefs ->
            prefs[alertsJsonKey] = "[]"
        }
    }

    private fun encodeAlerts(items: List<PushAlertItem>): String {
        val array = JSONArray()
        items.forEach { item ->
            val obj = JSONObject().apply {
                put("id", item.id)
                put("title", item.title)
                put("body", item.body)
                put("targetUrl", item.targetUrl)
                put("timestampMillis", item.timestampMillis)
                put("isRead", item.isRead)
                put("isTest", item.isTest)
            }
            array.put(obj)
        }
        return array.toString()
    }

    private fun decodeAlerts(raw: String?): List<PushAlertItem> {
        if (raw.isNullOrBlank()) return emptyList()
        return runCatching {
            val array = JSONArray(raw)
            buildList {
                for (i in 0 until array.length()) {
                    val obj = array.optJSONObject(i) ?: continue
                    val id = obj.optString("id")
                    val title = obj.optString("title")
                    val body = obj.optString("body")
                    if (id.isBlank() || (title.isBlank() && body.isBlank())) continue
                    val safeUrl = PortalConfig.resolveTrustedUrlOrDefault(obj.optString("targetUrl"))
                    add(
                        PushAlertItem(
                            id = id,
                            title = title,
                            body = body,
                            targetUrl = safeUrl,
                            timestampMillis = obj.optLong("timestampMillis", System.currentTimeMillis()),
                            isRead = obj.optBoolean("isRead", false),
                            isTest = obj.optBoolean("isTest", false),
                        )
                    )
                }
            }.sortedByDescending { it.timestampMillis }
        }.getOrDefault(emptyList())
    }
}
