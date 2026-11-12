package com.megaversity.wordcard

import android.app.Application
import android.app.NotificationChannel
import android.app.NotificationManager
import android.content.Context
import androidx.work.Configuration
import androidx.work.WorkManager
import com.megaversity.wordcard.data.ApiClient
import com.megaversity.wordcard.data.Repository
import com.megaversity.wordcard.data.SessionStore
import com.megaversity.wordcard.lock.LockCardStore

class WordCardApp : Application() {
    lateinit var session: SessionStore
        private set
    lateinit var api: ApiClient
        private set
    lateinit var repo: Repository
        private set
    lateinit var lockStore: LockCardStore
        private set

    override fun onCreate() {
        super.onCreate()
        session = SessionStore(this)
        api = ApiClient(session)
        repo = Repository(api, session)
        lockStore = LockCardStore(this)
        WorkManager.initialize(this, Configuration.Builder().build())
        createChannels()
    }

    private fun createChannels() {
        val nm = getSystemService(NotificationManager::class.java)
        nm.createNotificationChannel(NotificationChannel(CHANNEL_LOCK, "잠금화면 카드", NotificationManager.IMPORTANCE_MIN).apply {
            description = "잠금화면 단어 카드가 켜져 있는 동안 표시됩니다."
            setShowBadge(false)
        })
        nm.createNotificationChannel(NotificationChannel(CHANNEL_REMINDER, "학습 알림", NotificationManager.IMPORTANCE_DEFAULT).apply {
            description = "정한 시간에 오늘 학습을 알려 드립니다."
        })
    }

    companion object {
        const val CHANNEL_LOCK = "lock_screen"
        const val CHANNEL_REMINDER = "reminder"
    }
}

val Context.app: WordCardApp get() = applicationContext as WordCardApp
