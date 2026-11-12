package com.megaversity.wordcard.reminder

import android.Manifest
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import com.megaversity.wordcard.R
import com.megaversity.wordcard.WordCardApp
import com.megaversity.wordcard.app
import com.megaversity.wordcard.ui.MainActivity
import java.time.Duration
import java.time.LocalDateTime
import java.time.LocalTime
import java.util.concurrent.TimeUnit

/**
 * 학습 알림(6장 STEP 6 · 12.1) — 정한 시간(기본 20:00)에 오늘 학습이 남았으면 알려 준다.
 * 관리자 푸시(FCM)는 사용자 앱 발송 수단이 정해지면 따로 붙인다.
 */
class ReminderWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result {
        val app = applicationContext.app
        if (!app.session.isLoggedIn) return Result.success()
        val today = runCatching { app.repo.today() }.getOrNull() ?: return Result.success()
        if (today.state == "completed" || today.remainingWords == 0) return Result.success()
        if (ContextCompat.checkSelfPermission(applicationContext, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED &&
            android.os.Build.VERSION.SDK_INT >= 33) return Result.success()

        val open = PendingIntent.getActivity(applicationContext, 10,
            Intent(applicationContext, MainActivity::class.java).putExtra(MainActivity.EXTRA_ROUTE, "today"),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        val n = NotificationCompat.Builder(applicationContext, WordCardApp.CHANNEL_REMINDER)
            .setSmallIcon(R.drawable.ic_notification)
            .setContentTitle("오늘 학습 ${today.remainingWords}개만 남았어요.")
            .setContentText("약 ${today.remainingMinutes}분이면 끝나요.")
            .setContentIntent(open)
            .setAutoCancel(true)
            .build()
        runCatching { NotificationManagerCompat.from(applicationContext).notify(2001, n) }
        return Result.success()
    }

    companion object {
        /** 알림 시간에 맞춰 하루 한 번. 시간이 없으면 끈다. */
        fun schedule(context: Context, time: String?) {
            val wm = WorkManager.getInstance(context)
            if (time.isNullOrBlank()) {
                wm.cancelUniqueWork("reminder")
                return
            }
            val at = runCatching { LocalTime.parse(time) }.getOrDefault(LocalTime.of(20, 0))
            val now = LocalDateTime.now()
            var next = now.toLocalDate().atTime(at)
            if (!next.isAfter(now)) next = next.plusDays(1)
            val delay = Duration.between(now, next).toMinutes()
            wm.enqueueUniquePeriodicWork(
                "reminder", ExistingPeriodicWorkPolicy.UPDATE,
                PeriodicWorkRequestBuilder<ReminderWorker>(24, TimeUnit.HOURS).setInitialDelay(delay, TimeUnit.MINUTES).build(),
            )
        }
    }
}
