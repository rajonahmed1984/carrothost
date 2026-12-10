package com.carrothost.admin

import android.content.Intent
import android.os.Bundle
import android.text.InputFilter
import android.text.InputType
import android.view.View
import android.view.WindowManager
import android.webkit.CookieManager
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import com.carrothost.admin.databinding.ActivitySettingsBinding
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import java.util.concurrent.Executors

class SettingsActivity : AppCompatActivity() {

    private lateinit var binding: ActivitySettingsBinding
    private lateinit var store: SecurityStore
    private val ioExecutor = Executors.newSingleThreadExecutor()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        store = SecurityStore(this)
        if (store.isFlagSecureEnabled()) {
            window.setFlags(WindowManager.LayoutParams.FLAG_SECURE, WindowManager.LayoutParams.FLAG_SECURE)
        }

        binding = ActivitySettingsBinding.inflate(layoutInflater)
        setContentView(binding.root)

        binding.btnBack.setOnClickListener { finish() }

        bindState()
        bindActions()
    }

    override fun onDestroy() {
        ioExecutor.shutdownNow()
        super.onDestroy()
    }

    private fun bindState() {
        val hasPin = store.hasPin()
        binding.tvPinStatus.text = if (hasPin) {
            "Active (${store.getPinLength()}-digit PIN set)"
        } else {
            "No PIN configured yet"
        }
        binding.btnRemovePin.visibility = if (hasPin) View.VISIBLE else View.GONE

        val canBio = store.canUseBiometric(this)
        binding.switchBiometric.isEnabled = canBio
        binding.switchBiometric.isChecked = canBio && store.isBiometricEnabled()
        if (!canBio) {
            binding.switchBiometric.text = "Fingerprint / Biometric (No hardware enrolled on device)"
        }

        when (store.getLockMode()) {
            SecurityStore.LOCK_1_MIN -> binding.rbOneMinute.isChecked = true
            SecurityStore.LOCK_5_MIN -> binding.rbFiveMinutes.isChecked = true
            else -> binding.rbEveryTime.isChecked = true
        }

        binding.switchFlagSecure.isChecked = store.isFlagSecureEnabled()

        binding.switchMonitor.isChecked = store.isMonitorEnabled()
        binding.switchNotifyOrders.isChecked = store.isNotifyOrders()
        binding.switchNotifyTickets.isChecked = store.isNotifyTickets()
        binding.switchNotifyChat.isChecked = store.isNotifyChat()

        binding.tvSessionStatus.text = if (store.getDeviceToken() != null) {
            "Persistent OTP session active (auto-resumes without repeating OTP)."
        } else {
            "Sign in with OTP in the panel once to activate persistent mobile session."
        }
        binding.etServerUrl.setText(store.getBaseUrl())
    }

    private fun bindActions() {
        binding.btnSetPin.setOnClickListener { showSetPinDialog() }

        binding.btnRemovePin.setOnClickListener {
            MaterialAlertDialogBuilder(this)
                .setTitle("Remove PIN?")
                .setMessage("Are you sure you want to remove the app PIN lock?")
                .setPositiveButton("Remove") { _, _ ->
                    store.clearPin()
                    bindState()
                    Toast.makeText(this, "PIN removed.", Toast.LENGTH_SHORT).show()
                }
                .setNegativeButton("Cancel", null)
                .show()
        }

        binding.switchBiometric.setOnCheckedChangeListener { _, checked ->
            store.setBiometricEnabled(checked)
        }

        binding.radioLockMode.setOnCheckedChangeListener { _, checkedId ->
            val mode = when (checkedId) {
                R.id.rbOneMinute -> SecurityStore.LOCK_1_MIN
                R.id.rbFiveMinutes -> SecurityStore.LOCK_5_MIN
                else -> SecurityStore.LOCK_EVERY_TIME
            }
            store.setLockMode(mode)
        }

        binding.switchFlagSecure.setOnCheckedChangeListener { _, checked ->
            store.setFlagSecureEnabled(checked)
            if (checked) {
                window.setFlags(WindowManager.LayoutParams.FLAG_SECURE, WindowManager.LayoutParams.FLAG_SECURE)
            } else {
                window.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
            }
        }

        binding.switchMonitor.setOnCheckedChangeListener { _, checked ->
            store.setMonitorEnabled(checked)
            if (checked) {
                AdminMonitorService.start(this)
                CarrotHostApp.scheduleFallbackWorker(this)
            } else {
                AdminMonitorService.stop(this)
            }
        }

        binding.switchNotifyOrders.setOnCheckedChangeListener { _, checked -> store.setNotifyOrders(checked) }
        binding.switchNotifyTickets.setOnCheckedChangeListener { _, checked -> store.setNotifyTickets(checked) }
        binding.switchNotifyChat.setOnCheckedChangeListener { _, checked -> store.setNotifyChat(checked) }

        binding.btnTestNotif.setOnClickListener {
            if (!NotificationHelper.hasPostPermission(this)) {
                Toast.makeText(this, "Enable notification permission for CarrotHost Admin in Android settings.", Toast.LENGTH_LONG).show()
                return@setOnClickListener
            }
            NotificationHelper.notifyOrder(
                this,
                "Test Notification · CarrotHost Admin",
                "Live alerts for New Orders, Support Tickets, and Chat are working.",
                "/admin/dashboard",
            )
            Toast.makeText(this, "Test notification sent.", Toast.LENGTH_SHORT).show()
        }

        binding.btnSaveUrl.setOnClickListener {
            val url = binding.etServerUrl.text?.toString()?.trim().orEmpty()
            if (!url.startsWith("https://")) {
                Toast.makeText(this, "URL must start with https://", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            store.setBaseUrl(url)
            Toast.makeText(this, "Panel URL saved.", Toast.LENGTH_SHORT).show()
        }

        binding.btnSignOut.setOnClickListener {
            MaterialAlertDialogBuilder(this)
                .setTitle("Sign Out?")
                .setMessage("This will revoke your persistent mobile session and require OTP on next sign-in.")
                .setPositiveButton("Sign Out") { _, _ ->
                    store.setExplicitLogout(true)
                    store.resetNotificationBaselines()
                    ioExecutor.execute {
                        SessionApiClient.revokeDeviceToken(store)
                        runOnUiThread {
                            CookieManager.getInstance().removeAllCookies(null)
                            CookieManager.getInstance().flush()
                            val intent = Intent(this, MainActivity::class.java).apply {
                                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                            }
                            startActivity(intent)
                            finish()
                        }
                    }
                }
                .setNegativeButton("Cancel", null)
                .show()
        }
    }

    private fun showSetPinDialog() {
        val container = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val pinInput = EditText(this).apply {
            hint = "Enter 4 to 6 digit PIN"
            inputType = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_VARIATION_PASSWORD
            filters = arrayOf(InputFilter.LengthFilter(6))
        }
        val confirmInput = EditText(this).apply {
            hint = "Confirm PIN"
            inputType = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_VARIATION_PASSWORD
            filters = arrayOf(InputFilter.LengthFilter(6))
        }
        container.addView(pinInput)
        container.addView(confirmInput)

        MaterialAlertDialogBuilder(this)
            .setTitle("Set Security PIN")
            .setView(container)
            .setPositiveButton("Save PIN") { _, _ ->
                val pin = pinInput.text.toString().trim()
                val confirm = confirmInput.text.toString().trim()
                when {
                    pin.length !in 4..6 || !pin.all { it.isDigit() } ->
                        Toast.makeText(this, "PIN must be 4 to 6 digits.", Toast.LENGTH_SHORT).show()
                    pin != confirm ->
                        Toast.makeText(this, "PINs do not match.", Toast.LENGTH_SHORT).show()
                    else -> {
                        store.setPin(pin)
                        bindState()
                        Toast.makeText(this, "Security PIN saved.", Toast.LENGTH_SHORT).show()
                    }
                }
            }
            .setNegativeButton("Cancel", null)
            .show()
    }
}
