package com.megaversity.wordcard.lock

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.provider.Settings
import androidx.core.content.ContextCompat
import com.megaversity.wordcard.app
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch

/** 잠금화면 카드 켜기·끄기 — 앱 설정 화면과 알림의 "끄기"가 같이 쓴다 */
object LockScreen {
    fun canShowOverLock(context: Context) = Settings.canDrawOverlays(context)

    /** "다른 앱 위에 표시" 설정 화면(사용자가 직접 허용) */
    fun overlaySettingsIntent(context: Context) =
        Intent(Settings.ACTION_MANAGE_OVERLAY_PERMISSION, Uri.parse("package:${context.packageName}"))

    fun enable(context: Context) {
        context.app.lockStore.enabled = true
        ContextCompat.startForegroundService(context, Intent(context, LockScreenService::class.java))
        LockSyncWorker.syncNow(context)
        LockSyncWorker.schedulePeriodic(context)
        syncServer(context, true)
    }

    fun disable(context: Context) {
        context.app.lockStore.enabled = false
        context.stopService(Intent(context, LockScreenService::class.java))
        LockSyncWorker.cancel(context)
        syncServer(context, false)
    }

    /** 켜져 있으면 서비스가 살아 있게(앱 실행·부팅 때) */
    fun ensureRunning(context: Context) {
        if (context.app.lockStore.enabled && context.app.session.isLoggedIn) {
            runCatching { ContextCompat.startForegroundService(context, Intent(context, LockScreenService::class.java)) }
            LockSyncWorker.schedulePeriodic(context)
        }
    }

    private fun syncServer(context: Context, on: Boolean) {
        if (!context.app.session.isLoggedIn) return
        CoroutineScope(Dispatchers.IO).launch { runCatching { context.app.repo.updatePreferences(mapOf("lock_screen_enabled" to on)) } }
    }
}

/** 재부팅·앱 업데이트 뒤 다시 켜기 */
class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == Intent.ACTION_BOOT_COMPLETED || intent.action == Intent.ACTION_MY_PACKAGE_REPLACED) {
            LockScreen.ensureRunning(context)
        }
    }
}
