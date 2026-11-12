package com.megaversity.wordcard.lock

import android.content.Context
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import com.megaversity.wordcard.app
import com.megaversity.wordcard.data.ApiException
import java.util.concurrent.TimeUnit

/** 잠금화면 응답 보내기 + 카드 묶음 새로 받기(인터넷 있을 때) */
class LockSyncWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result {
        val app = applicationContext.app
        if (!app.session.isLoggedIn) return Result.success()
        return try {
            val pending = app.lockStore.pending()
            if (pending.isNotEmpty()) {
                app.repo.sendLockAnswers(pending)
                app.lockStore.removeSent(pending)
            }
            val res = app.repo.lockCards(30)
            app.lockStore.replaceCards(res.cards, res.preferences, res.context)
            Result.success()
        } catch (e: ApiException) {
            if (e.isAuth || e.isBlocked) Result.success() else Result.retry()
        }
    }

    companion object {
        private val net = Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()

        /** 지금 한 번(응답이 쌓였을 때·앱을 열 때) */
        fun syncNow(context: Context) {
            WorkManager.getInstance(context).enqueueUniqueWork(
                "lock_sync_now", ExistingWorkPolicy.REPLACE,
                OneTimeWorkRequestBuilder<LockSyncWorker>().setConstraints(net).build(),
            )
        }

        /** 3시간마다 — 복습 예정 단어가 바뀌므로 */
        fun schedulePeriodic(context: Context) {
            WorkManager.getInstance(context).enqueueUniquePeriodicWork(
                "lock_sync", ExistingPeriodicWorkPolicy.KEEP,
                PeriodicWorkRequestBuilder<LockSyncWorker>(3, TimeUnit.HOURS).setConstraints(net).build(),
            )
        }

        fun cancel(context: Context) {
            WorkManager.getInstance(context).cancelUniqueWork("lock_sync")
        }
    }
}
