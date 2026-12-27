package com.example.security

import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.provider.Settings
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_STRONG
import androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_WEAK
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity
import com.example.R

enum class BiometricReadiness(val jsCode: String) {
    READY("READY"),
    NONE_ENROLLED("NONE_ENROLLED"),
    NO_HARDWARE("NO_HARDWARE"),
    UNAVAILABLE("UNAVAILABLE"),
}

data class BiometricCapabilities(
    val readiness: BiometricReadiness,
    val hasHardware: Boolean,
    val isEnrolled: Boolean,
    val authenticators: Int,
) {
    val canAuthenticate: Boolean get() = readiness == BiometricReadiness.READY
    val statusCode: String get() = readiness.jsCode
}

object BiometricHelper {

    private const val ALLOWED_AUTHENTICATORS = BIOMETRIC_STRONG or BIOMETRIC_WEAK

    /**
     * Checks strong, weak, and combined biometric authenticators separately so OEM
     * devices (Samsung, Xiaomi, Oppo, Vivo, Realme, Tecno, Infinix, Pixel) accurately
     * report enrolled fingerprint/biometric sensors across Android 7–16+.
     */
    fun getCapabilities(context: Context): BiometricCapabilities {
        val manager = BiometricManager.from(context)
        val hasFingerprintFeature = runCatching {
            context.packageManager.hasSystemFeature(PackageManager.FEATURE_FINGERPRINT)
        }.getOrDefault(false)

        val strongStatus = manager.canAuthenticate(BIOMETRIC_STRONG)
        if (strongStatus == BiometricManager.BIOMETRIC_SUCCESS) {
            return BiometricCapabilities(
                readiness = BiometricReadiness.READY,
                hasHardware = true,
                isEnrolled = true,
                authenticators = BIOMETRIC_STRONG,
            )
        }

        val weakStatus = manager.canAuthenticate(BIOMETRIC_WEAK)
        if (weakStatus == BiometricManager.BIOMETRIC_SUCCESS) {
            return BiometricCapabilities(
                readiness = BiometricReadiness.READY,
                hasHardware = true,
                isEnrolled = true,
                authenticators = BIOMETRIC_WEAK,
            )
        }

        val combinedStatus = manager.canAuthenticate(ALLOWED_AUTHENTICATORS)
        if (combinedStatus == BiometricManager.BIOMETRIC_SUCCESS) {
            return BiometricCapabilities(
                readiness = BiometricReadiness.READY,
                hasHardware = true,
                isEnrolled = true,
                authenticators = ALLOWED_AUTHENTICATORS,
            )
        }

        val statuses = listOf(strongStatus, weakStatus, combinedStatus)

        if (statuses.any { it == BiometricManager.BIOMETRIC_ERROR_NONE_ENROLLED }) {
            return BiometricCapabilities(
                readiness = BiometricReadiness.NONE_ENROLLED,
                hasHardware = true,
                isEnrolled = false,
                authenticators = 0,
            )
        }

        val allNoHardware = statuses.all {
            it == BiometricManager.BIOMETRIC_ERROR_NO_HARDWARE ||
                it == BiometricManager.BIOMETRIC_ERROR_UNSUPPORTED
        }
        if (allNoHardware && !hasFingerprintFeature) {
            return BiometricCapabilities(
                readiness = BiometricReadiness.NO_HARDWARE,
                hasHardware = false,
                isEnrolled = false,
                authenticators = 0,
            )
        }

        return BiometricCapabilities(
            readiness = if (hasFingerprintFeature && allNoHardware) {
                BiometricReadiness.NONE_ENROLLED
            } else {
                BiometricReadiness.UNAVAILABLE
            },
            hasHardware = hasFingerprintFeature || !allNoHardware,
            isEnrolled = false,
            authenticators = 0,
        )
    }

    fun getStatus(context: Context): Int {
        return when (getCapabilities(context).readiness) {
            BiometricReadiness.READY -> BiometricManager.BIOMETRIC_SUCCESS
            BiometricReadiness.NONE_ENROLLED -> BiometricManager.BIOMETRIC_ERROR_NONE_ENROLLED
            BiometricReadiness.NO_HARDWARE -> BiometricManager.BIOMETRIC_ERROR_NO_HARDWARE
            BiometricReadiness.UNAVAILABLE -> BiometricManager.BIOMETRIC_ERROR_HW_UNAVAILABLE
        }
    }

    fun canAuthenticate(context: Context): Boolean {
        return getCapabilities(context).canAuthenticate
    }

    fun openEnrollSettings(context: Context) {
        val enrollIntent = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            Intent(Settings.ACTION_BIOMETRIC_ENROLL).apply {
                putExtra(
                    Settings.EXTRA_BIOMETRIC_AUTHENTICATORS_ALLOWED,
                    ALLOWED_AUTHENTICATORS,
                )
            }
        } else {
            Intent(Settings.ACTION_SECURITY_SETTINGS)
        }
        runCatching {
            enrollIntent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            context.startActivity(enrollIntent)
        }.onFailure {
            runCatching {
                val fallback = Intent(Settings.ACTION_SECURITY_SETTINGS).apply {
                    addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
                }
                context.startActivity(fallback)
            }
        }
    }

    fun authenticate(
        activity: FragmentActivity,
        title: String = activity.getString(R.string.biometric_prompt_title),
        subtitle: String = activity.getString(R.string.biometric_prompt_subtitle),
        negativeButtonText: String = activity.getString(R.string.biometric_prompt_negative),
        onSuccess: () -> Unit,
        onError: (errorCode: Int, message: String) -> Unit = { _, _ -> },
        onFailed: () -> Unit = {},
    ) {
        val caps = getCapabilities(activity)
        if (!caps.canAuthenticate) {
            val (code, message) = when (caps.readiness) {
                BiometricReadiness.NONE_ENROLLED ->
                    BiometricPrompt.ERROR_NO_BIOMETRICS to activity.getString(R.string.biometric_msg_none_enrolled)
                BiometricReadiness.NO_HARDWARE ->
                    BiometricPrompt.ERROR_HW_NOT_PRESENT to activity.getString(R.string.biometric_msg_no_hardware)
                else ->
                    BiometricPrompt.ERROR_HW_UNAVAILABLE to activity.getString(R.string.biometric_msg_hw_unavailable)
            }
            onError(code, message)
            return
        }

        val executor = ContextCompat.getMainExecutor(activity)
        val callback = object : BiometricPrompt.AuthenticationCallback() {
            override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                super.onAuthenticationSucceeded(result)
                onSuccess()
            }

            override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                super.onAuthenticationError(errorCode, errString)
                val friendlyMessage = when (errorCode) {
                    BiometricPrompt.ERROR_NO_BIOMETRICS ->
                        activity.getString(R.string.biometric_msg_none_enrolled)
                    BiometricPrompt.ERROR_HW_NOT_PRESENT ->
                        activity.getString(R.string.biometric_msg_no_hardware)
                    BiometricPrompt.ERROR_HW_UNAVAILABLE ->
                        activity.getString(R.string.biometric_msg_hw_unavailable)
                    BiometricPrompt.ERROR_LOCKOUT ->
                        activity.getString(R.string.biometric_msg_lockout)
                    BiometricPrompt.ERROR_LOCKOUT_PERMANENT ->
                        activity.getString(R.string.biometric_msg_lockout_permanent)
                    else -> errString.toString()
                }
                onError(errorCode, friendlyMessage)
            }

            override fun onAuthenticationFailed() {
                super.onAuthenticationFailed()
                onFailed()
            }
        }

        val prompt = BiometricPrompt(activity, executor, callback)
        val promptInfo = BiometricPrompt.PromptInfo.Builder()
            .setTitle(title)
            .setSubtitle(subtitle)
            .setNegativeButtonText(negativeButtonText)
            .setConfirmationRequired(false)
            .setAllowedAuthenticators(caps.authenticators)
            .build()

        runCatching {
            prompt.authenticate(promptInfo)
        }.onFailure { err ->
            onError(
                BiometricPrompt.ERROR_CANCELED,
                err.message ?: activity.getString(R.string.biometric_msg_failed),
            )
        }
    }
}
