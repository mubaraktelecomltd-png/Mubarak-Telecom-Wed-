package com.example.util

import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone

/**
 * Single source of truth for Bangladesh Standard Time (Asia/Dhaka, UTC+06:00).
 * Uses SimpleDateFormat with explicit Locale.US and Asia/Dhaka TimeZone for full
 * compatibility across API 24–37+ without requiring core library desugaring.
 */
object BangladeshTime {
    const val ZONE_ID: String = "Asia/Dhaka"
    const val UTC_OFFSET_MINUTES: Int = 360
    const val SHORT_LABEL: String = "BST"

    val timeZone: TimeZone
        get() = TimeZone.getTimeZone(ZONE_ID)

    fun enforceProcessDefault() {
        runCatching {
            TimeZone.setDefault(timeZone)
        }
    }

    fun formatHeaderClock(millis: Long = System.currentTimeMillis()): String {
        return formatPattern("hh:mm a · dd MMM", millis)
    }

    fun formatDateTime(millis: Long = System.currentTimeMillis()): String {
        return formatPattern("dd MMM yyyy, hh:mm a", millis)
    }

    fun formatIso(millis: Long = System.currentTimeMillis()): String {
        val base = formatPattern("yyyy-MM-dd'T'HH:mm:ss", millis)
        return "$base+06:00"
    }

    private fun formatPattern(pattern: String, millis: Long): String {
        val sdf = SimpleDateFormat(pattern, Locale.US)
        sdf.timeZone = timeZone
        return sdf.format(Date(millis))
    }

    /**
     * Milliseconds remaining until the start of the next whole minute so live
     * clock tickers update right on the minute boundary with minimal wake-ups.
     */
    fun millisUntilNextMinute(nowMillis: Long = System.currentTimeMillis()): Long {
        val remainder = nowMillis % 60_000L
        return (60_000L - remainder).coerceIn(1_000L, 60_000L)
    }
}
