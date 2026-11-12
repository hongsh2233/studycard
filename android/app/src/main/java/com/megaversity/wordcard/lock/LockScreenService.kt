package com.megaversity.wordcard.lock

import android.app.Notification
import android.app.PendingIntent
import android.app.Service
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.ServiceInfo
import android.media.AudioManager
import android.os.Build
import android.os.IBinder
import android.provider.Settings
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import com.megaversity.wordcard.R
import com.megaversity.wordcard.WordCardApp
import com.megaversity.wordcard.app
import com.megaversity.wordcard.ui.MainActivity

/**
 * 잠금화면 카드 상시 서비스 — 화면이 꺼지는 순간(SCREEN_OFF) 카드 화면을 미리 띄워 두면,
 * 사용자가 화면을 켰을 때 잠금화면 위에 단어 카드가 바로 보인다(켤 때 띄우면 늦게 보임).
 * 사용자가 설정에서 켠 경우에만 돈다. 통화 중에는 띄우지 않는다. 광고 없음.
 */
class LockScreenService : Service() {

    private val screenOff = object : BroadcastReceiver() {
        override fun onReceive(context: Context, intent: Intent) {
            if (intent.action == Intent.ACTION_SCREEN_OFF) showCard(context)
        }
    }

    override fun onCreate() {
        super.onCreate()
        ServiceCompat.startForeground(
            this, NOTIFICATION_ID, notification(),
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.UPSIDE_DOWN_CAKE) ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE else 0,
        )
        ContextCompat.registerReceiver(this, screenOff, IntentFilter(Intent.ACTION_SCREEN_OFF), ContextCompat.RECEIVER_NOT_EXPORTED)
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (!app.lockStore.enabled) {
            stopSelf()
            return START_NOT_STICKY
        }
        return START_STICKY
    }

    override fun onDestroy() {
        runCatching { unregisterReceiver(screenOff) }
        super.onDestroy()
    }

    override fun onBind(intent: Intent?): IBinder? = null

    private fun notification(): Notification {
        val open = PendingIntent.getActivity(this, 0, Intent(this, MainActivity::class.java).putExtra(MainActivity.EXTRA_ROUTE, "settings"),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        val stop = PendingIntent.getBroadcast(this, 1, Intent(this, StopReceiver::class.java), PendingIntent.FLAG_IMMUTABLE)
        return NotificationCompat.Builder(this, WordCardApp.CHANNEL_LOCK)
            .setSmallIcon(R.drawable.ic_notification)
            .setContentTitle("잠금화면 단어 카드 켜짐")
            .setContentText("화면을 켤 때마다 단어 카드가 나옵니다.")
            .setContentIntent(open)
            .addAction(0, "끄기", stop)
            .setOngoing(true)
            .setPriority(NotificationCompat.PRIORITY_MIN)
            .setCategory(NotificationCompat.CATEGORY_SERVICE)
            .build()
    }

    /** 알림의 "끄기" — 앱을 열지 않고 바로 끈다 */
    class StopReceiver : BroadcastReceiver() {
        override fun onReceive(context: Context, intent: Intent) = LockScreen.disable(context)
    }

    companion object {
        const val NOTIFICATION_ID = 1001

        fun showCard(context: Context) {
            val app = context.app
            if (!app.lockStore.enabled || !app.session.isLoggedIn) return
            if (app.lockStore.cards.isEmpty()) {
                LockSyncWorker.syncNow(context)
                return
            }
            // 통화 중·영상통화 중에는 띄우지 않는다
            val audio = context.getSystemService(AudioManager::class.java)
            if (audio.mode == AudioManager.MODE_IN_CALL || audio.mode == AudioManager.MODE_IN_COMMUNICATION || audio.mode == AudioManager.MODE_RINGTONE) return
            // Android 10+는 "다른 앱 위에 표시" 허용이 있어야 백그라운드에서 화면을 띄울 수 있다
            if (!Settings.canDrawOverlays(context)) return
            context.startActivity(
                Intent(context, LockActivity::class.java).addFlags(
                    Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_NO_ANIMATION or Intent.FLAG_ACTIVITY_EXCLUDE_FROM_RECENTS,
                ),
            )
        }
    }
}
