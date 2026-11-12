package com.megaversity.wordcard.lock

import android.app.KeyguardManager
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.os.Build
import android.os.Bundle
import android.view.WindowManager
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import com.megaversity.wordcard.app
import com.megaversity.wordcard.data.Card
import com.megaversity.wordcard.ui.MainActivity
import com.megaversity.wordcard.ui.components.PrimaryButton
import com.megaversity.wordcard.ui.components.SecondaryButton
import com.megaversity.wordcard.ui.components.WordCardView
import com.megaversity.wordcard.ui.components.rememberAudioPlayer
import com.megaversity.wordcard.ui.theme.C
import com.megaversity.wordcard.ui.theme.WordCardTheme
import java.time.LocalTime
import java.time.format.DateTimeFormatter

/**
 * 잠금화면 위 단어 카드.
 * - 잠금을 막지 않는다: "닫기"는 언제나 보이고, 지문 등으로 잠금이 풀리면(카드를 만지기 전이면) 바로 닫힌다.
 * - 화면을 켜지 않는다(꺼진 화면을 우리가 켜지 않음) — 사용자가 켰을 때 보일 뿐.
 * - 알아요/몰라요는 기기에 쌓았다가 인터넷 될 때 보낸다.
 * - 광고 없음.
 */
class LockActivity : ComponentActivity() {
    private var card by mutableStateOf<Card?>(null)
    private var touched = false

    private val userPresent = object : BroadcastReceiver() {
        override fun onReceive(context: Context, intent: Intent) {
            // 지문·비밀번호로 잠금이 풀렸는데 카드를 아직 안 만졌으면 방해하지 않고 닫는다.
            // 잠금이 아예 없는 기기는 화면을 켜자마자 이 신호가 오므로 그때는 닫지 않는다.
            val secure = getSystemService(KeyguardManager::class.java).isDeviceSecure
            if (!touched && secure) finish()
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
            setShowWhenLocked(true)
            setTurnScreenOn(false)
        } else {
            // Android 8.0 — 같은 동작을 창 플래그로
            @Suppress("DEPRECATION")
            window.addFlags(WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED)
        }
        enableEdgeToEdge()
        ContextCompat.registerReceiver(this, userPresent, IntentFilter(Intent.ACTION_USER_PRESENT), ContextCompat.RECEIVER_NOT_EXPORTED)
        card = app.lockStore.nextCard()
        if (card == null) {
            finish()
            return
        }
        val pref = app.lockStore.preferences
        setContent {
            WordCardTheme(pref.fontSize, pref.reduceMotion) {
                card?.let { c -> LockScreenContent(c) }
            }
        }
    }

    /** 화면이 다시 꺼졌다 켜질 때(이미 떠 있으면) — 다음 카드로 */
    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        touched = false
        app.lockStore.nextCard()?.let { card = it }
    }

    override fun onDestroy() {
        runCatching { unregisterReceiver(userPresent) }
        super.onDestroy()
    }

    private fun answer(known: Boolean) {
        val c = card ?: return
        app.lockStore.addAnswer(c.id, known)
        if (app.lockStore.pending().size >= 5) LockSyncWorker.syncNow(this)
        finish()
    }

    /** 앱에서 더 학습 — 잠금을 풀고(사용자 인증) 앱을 연다 */
    private fun openApp(route: String) {
        val km = getSystemService(KeyguardManager::class.java)
        val open = {
            startActivity(Intent(this, MainActivity::class.java).putExtra(MainActivity.EXTRA_ROUTE, route).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
            finish()
        }
        if (km.isKeyguardLocked) {
            km.requestDismissKeyguard(this, object : KeyguardManager.KeyguardDismissCallback() {
                override fun onDismissSucceeded() = open()
            })
        } else open()
    }

    @Composable
    private fun LockScreenContent(c: Card) {
        var revealed by remember(c.id) { mutableStateOf(false) }
        val player = rememberAudioPlayer()
        val now = remember { LocalTime.now().format(DateTimeFormatter.ofPattern("a h:mm")) }
        Column(
            Modifier.fillMaxSize().background(C.Background).safeDrawingPadding().padding(horizontal = 20.dp).verticalScroll(rememberScrollState()),
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            Row(Modifier.fillMaxWidth().padding(top = 12.dp), verticalAlignment = Alignment.CenterVertically) {
                Text(now, style = MaterialTheme.typography.titleLarge, modifier = Modifier.weight(1f))
                TextButton(onClick = { finish() }, modifier = Modifier.heightIn(min = 48.dp)) {
                    Text("닫기", style = MaterialTheme.typography.titleMedium, color = C.Text2)
                }
            }
            Text("오늘의 단어", style = MaterialTheme.typography.bodySmall)
            WordCardView(c, revealed, player, onAudioError = { Toast.makeText(this@LockActivity, "발음을 재생할 수 없습니다(인터넷 확인).", Toast.LENGTH_SHORT).show() })
            if (!revealed) {
                PrimaryButton("뜻 보기", { touched = true; revealed = true })
            } else {
                Text("이 단어를 알고 있나요?", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    SecondaryButton("✕ 몰라요", { answer(false) }, Modifier.weight(1f), color = C.Error)
                    PrimaryButton("✓ 알아요", { answer(true) }, Modifier.weight(1f))
                }
            }
            Spacer(Modifier.height(4.dp))
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                TextButton(onClick = { touched = true; openApp("today") }, modifier = Modifier.heightIn(min = 48.dp)) { Text("앱에서 더 학습하기", color = C.Primary) }
                TextButton(onClick = { touched = true; openApp("settings") }, modifier = Modifier.heightIn(min = 48.dp)) { Text("잠금화면 카드 끄기", color = C.Text2) }
            }
            Spacer(Modifier.height(12.dp))
        }
    }
}
