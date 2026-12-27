package com.example.security

import android.content.Context
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_STRONG
import androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_WEAK
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity
import com.example.R

object BiometricHelper {

    private const val ALLOWED_AUTHENTICATORS = BIOMETRIC_STRONG or BIOMETRIC_WEAK

    /**
     * Checks biometric readiness with safe OEM fallback when a device reports
     * UNSUPPORTED for combined strong+weak authenticators.
     */
    fun getStatus(context: Context): Int {
        val manager = BiometricManager.from(context)
        val combined = manager.canAuthenticate(ALLOWED_AUTHENTICATORS)
        if (combined != BiometricManager.BIOMETRIC_ERROR_UNSUPPORTED) {
            return combined
        }
        val weak = manager.canAuthenticate(BIOMETRIC_WEAK)
        if (weak == BiometricManager.BIOMETRIC_SUCCESS) return weak
        val strong = manager.canAuthenticate(BIOMETRIC_STRONG)
        if (strong == BiometricManager.BIOMETRIC_SUCCESS) return strong
        return weak
    }

    fun canAuthenticate(context: Context): Boolean {
        return getStatus(context) == BiometricManager.BIOMETRIC_SUCCESS
    }

    private fun resolveAllowedAuthenticators(context: Context): Int {
        val manager = BiometricManager.from(context)
        if (manager.canAuthenticate(ALLOWED_AUTHENTICATORS) == BiometricManager.BIOMETRIC_SUCCESS) {
            return ALLOWED_AUTHENTICATORS
        }
        if (manager.canAuthenticate(BIOMETRIC_WEAK) == BiometricManager.BIOMETRIC_SUCCESS) {
            return BIOMETRIC_WEAK
        }
        return BIOMETRIC_STRONG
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
        val status = getStatus(activity)
        if (status != BiometricManager.BIOMETRIC_SUCCESS) {
            val (code, message) = when (status) {
                BiometricManager.BIOMETRIC_ERROR_NONE_ENROLLED ->
                    BiometricPrompt.ERROR_NO_BIOMETRICS to activity.getString(R.string.biometric_msg_none_enrolled)
                BiometricManager.BIOMETRIC_ERROR_NO_HARDWARE ->
                    BiometricPrompt.ERROR_HW_NOT_PRESENT to activity.getString(R.string.biometric_msg_no_hardware)
                else ->
                    BiometricPrompt.ERROR_HW_UNAVAILABLE to activity.getString(R.string.biometric_msg_hw_unavailable)
            }
            onError(code, message)
            return
        }

        val authenticators = resolveAllowedAuthenticators(activity)
        val executor = ContextCompat.getMainExecutor(activity)
        val callback = object : BiometricPrompt.AuthenticationCallback() {
            override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                super.onAuthenticationSucceeded(result)
                onSuccess()
            }

            override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                super.onAuthenticationError(errorCode, errString)
                onError(errorCode, errString.toString())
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
            .setAllowedAuthenticators(authenticators)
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
