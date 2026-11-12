package com.megaversity.wordcard.ui.main

import android.app.TimePickerDialog
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.LifecycleResumeEffect
import com.megaversity.wordcard.app
import com.megaversity.wordcard.lock.LockScreen
import com.megaversity.wordcard.reminder.ReminderWorker
import com.megaversity.wordcard.ui.LocalAppState
import com.megaversity.wordcard.ui.components.AppCard
import com.megaversity.wordcard.ui.components.ChoiceCard
import com.megaversity.wordcard.ui.components.ScreenTitle
import com.megaversity.wordcard.ui.components.SecondaryButton
import com.megaversity.wordcard.ui.components.rememberLockEnabler
import com.megaversity.wordcard.ui.components.rememberNotificationPermission
import com.megaversity.wordcard.ui.theme.C
import com.megaversity.wordcard.ui.userMessage
import kotlinx.coroutines.launch

/**
 * 설정/마이페이지(설계서 12장) — 학습 · 뜻 표시 · 발음 · 접근성 · 잠금화면 카드 · 계정.
 * 관리자가 변경을 막은 항목(allowUser…=false)은 "변경 불가" 안내.
 */
@Composable
fun SettingsScreen(onSignedOut: () -> Unit) {
    val state = LocalAppState.current
    val ctx = LocalContext.current
    val scope = rememberCoroutineScope()
    val p = state.prefs
    var error by remember { mutableStateOf<String?>(null) }
    var lockOn by remember { mutableStateOf(ctx.app.lockStore.enabled) }
    var lockAllowed by remember { mutableStateOf(LockScreen.canShowOverLock(ctx)) }
    var confirmWithdraw by remember { mutableStateOf(false) }
    val enableLock = rememberLockEnabler { ok -> lockOn = ok; lockAllowed = LockScreen.canShowOverLock(ctx) }
    val askNotify = rememberNotificationPermission()

    LifecycleResumeEffect(Unit) {
        lockAllowed = LockScreen.canShowOverLock(ctx)
        lockOn = ctx.app.lockStore.enabled
        scope.launch { runCatching { state.updatePrefs(state.app.repo.preferences()) } }
        onPauseOrDispose { }
    }

    fun save(changes: Map<String, Any?>) {
        error = null
        scope.launch {
            runCatching { state.app.repo.updatePreferences(changes) }
                .onSuccess { state.updatePrefs(it) }
                .onFailure { error = it.userMessage() }
        }
    }

    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 22.dp, vertical = 24.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
        ScreenTitle("설정")
        error?.let { Text("⚠ $it", color = C.Error, style = MaterialTheme.typography.bodyMedium) }

        Section("잠금화면 단어 카드") {
            Toggle("화면을 켤 때 단어 카드 보기", lockOn) { on ->
                if (on) enableLock() else { LockScreen.disable(ctx); lockOn = false }
            }
            if (lockOn && !lockAllowed) {
                Text("‘다른 앱 위에 표시’가 꺼져 있어 카드가 나오지 않아요.", color = C.Warning, style = MaterialTheme.typography.bodyMedium)
                SecondaryButton("허용하러 가기", enableLock)
            }
            Text("잠금 해제를 막지 않으며 광고가 없습니다.", style = MaterialTheme.typography.bodySmall)
        }

        Section("학습") {
            Label("하루 목표")
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf(10, 20, 30).forEach { n -> ChoiceCard("$n", p.dailyGoal == n, { save(mapOf("daily_goal" to n)) }, Modifier.weight(1f)) }
            }
            Label("알림 시간")
            ChoiceCard(p.notificationTime ?: "끔", p.notificationTime != null, {
                val (h, m) = (p.notificationTime ?: "20:00").split(":").map { it.toInt() }
                TimePickerDialog(ctx, { _, hh, mm ->
                    val t = "%02d:%02d".format(hh, mm)
                    askNotify()
                    save(mapOf("notification_time" to t))
                    ReminderWorker.schedule(ctx, t)
                }, h, m, false).show()
            }, sub = "눌러서 시간 바꾸기")
            if (p.notificationTime != null) TextButton(onClick = { save(mapOf("notification_time" to null)); ReminderWorker.schedule(ctx, null) }) { Text("알림 끄기", color = C.Text2) }
        }

        Section("날씨 지역") {
            Text("지역 날씨(비·눈·더위·추위)에 어울리는 단어를 더 자주 보여 드려요. 휴대폰 위치는 쓰지 않습니다.", style = MaterialTheme.typography.bodySmall)
            var open by remember { mutableStateOf(false) }
            ChoiceCard(REGIONS.firstOrNull { it.first == p.region }?.second ?: "서울", true, { open = !open }, sub = if (open) "접기" else "눌러서 바꾸기")
            if (open) REGIONS.forEach { (k, v) -> ChoiceCard(v, p.region == k, { save(mapOf("region" to k)); open = false }) }
        }

        Section("뜻 표시") {
            if (!p.canChangeDefinitionMode) Text("관리자 설정으로 정해져 있어 바꿀 수 없습니다.", color = C.Text2, style = MaterialTheme.typography.bodyMedium)
            listOf("ko" to "영한", "en" to "영영", "ko_en" to "영한 + 영영").forEach { (k, v) ->
                ChoiceCard(v, p.definitionMode == k, { save(mapOf("definition_mode" to k)) }, enabled = p.canChangeDefinitionMode)
            }
        }

        Section("발음") {
            if (!p.canChangePronunciationMode) Text("관리자 설정으로 정해져 있어 바꿀 수 없습니다.", color = C.Text2, style = MaterialTheme.typography.bodyMedium)
            listOf("us" to "미국식", "uk" to "영국식", "both" to "둘 다").forEach { (k, v) ->
                ChoiceCard(v, p.pronunciationMode == k, { save(mapOf("pronunciation_mode" to k)) }, enabled = p.canChangePronunciationMode)
            }
            // 발음 파일이 없는 단어는 휴대폰 내장 음성으로 읽는다
            val device = com.megaversity.wordcard.ui.components.DeviceTts.available.value
            LaunchedEffect(Unit) { com.megaversity.wordcard.ui.components.DeviceTts.init(ctx) }
            Text(
                "휴대폰 음성: 미국 ${if (device["us"] == true) "✓ 있음" else "✕ 없음"} · 영국 ${if (device["uk"] == true) "✓ 있음" else "✕ 없음"}",
                style = MaterialTheme.typography.bodyMedium, color = if (device.values.all { it }) C.Text2 else C.Warning,
            )
            if (!device.values.all { it }) {
                Text("발음 파일이 없는 단어는 휴대폰 음성으로 읽어요. 영어 음성이 없으면 설치해 주세요.", style = MaterialTheme.typography.bodySmall)
                SecondaryButton("휴대폰 영어 음성 설치", {
                    runCatching { ctx.startActivity(android.content.Intent(android.speech.tts.TextToSpeech.Engine.ACTION_INSTALL_TTS_DATA).addFlags(android.content.Intent.FLAG_ACTIVITY_NEW_TASK)) }
                        .onFailure { runCatching { ctx.startActivity(android.content.Intent("com.android.settings.TTS_SETTINGS").addFlags(android.content.Intent.FLAG_ACTIVITY_NEW_TASK)) } }
                })
            }
        }

        Section("보기 편하게") {
            Label("글자 크기")
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("normal" to "보통", "large" to "크게", "xlarge" to "아주 크게").forEach { (k, v) ->
                    ChoiceCard(v, p.fontSize == k, { save(mapOf("font_size" to k)) }, Modifier.weight(1f))
                }
            }
            Toggle("모션 줄이기", p.reduceMotion) { save(mapOf("reduce_motion" to it)) }
            Toggle("단어 발음 자동 재생", p.autoPlayAudio) { save(mapOf("auto_play_audio" to it)) }
        }

        Section("계정") {
            val user = state.user
            Text(user?.email ?: "", style = MaterialTheme.typography.titleMedium)
            Text("가입 방식: " + mapOf("email" to "이메일", "google" to "Google", "kakao" to "Kakao").getOrDefault(user?.provider ?: "email", "이메일"), style = MaterialTheme.typography.bodySmall)
            SecondaryButton("로그아웃", {
                scope.launch {
                    LockScreen.disable(ctx)
                    ctx.app.lockStore.clear()
                    state.app.repo.logout()
                    state.signedOut()
                    onSignedOut()
                }
            })
            TextButton(onClick = { confirmWithdraw = true }, modifier = Modifier.heightIn(min = 48.dp)) { Text("회원 탈퇴", color = C.Error) }
        }
    }

    if (confirmWithdraw) {
        AlertDialog(
            onDismissRequest = { confirmWithdraw = false },
            title = { Text("회원 탈퇴") },
            text = { Text("탈퇴하면 로그인할 수 없고 학습 기록을 더 이상 볼 수 없습니다. 정말 탈퇴할까요?", style = MaterialTheme.typography.bodyLarge) },
            confirmButton = {
                TextButton(onClick = {
                    confirmWithdraw = false
                    scope.launch {
                        runCatching { state.app.repo.withdraw() }
                            .onSuccess { LockScreen.disable(ctx); ctx.app.lockStore.clear(); state.signedOut("탈퇴 처리했습니다."); onSignedOut() }
                            .onFailure { error = it.userMessage() }
                    }
                }) { Text("탈퇴", color = C.Error) }
            },
            dismissButton = { TextButton(onClick = { confirmWithdraw = false }) { Text("취소") } },
        )
    }
}

/** 서버 WeatherService::REGIONS와 같은 키 */
private val REGIONS = listOf(
    "seoul" to "서울", "busan" to "부산", "daegu" to "대구", "incheon" to "인천", "gwangju" to "광주", "daejeon" to "대전",
    "ulsan" to "울산", "sejong" to "세종", "gyeonggi" to "경기", "gangwon" to "강원", "chungbuk" to "충북", "chungnam" to "충남",
    "jeonbuk" to "전북", "jeonnam" to "전남", "gyeongbuk" to "경북", "gyeongnam" to "경남", "jeju" to "제주",
)

@Composable
private fun Section(title: String, content: @Composable () -> Unit) {
    AppCard {
        Text(title, style = MaterialTheme.typography.titleLarge, modifier = Modifier.padding(bottom = 8.dp))
        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) { content() }
    }
}

@Composable
private fun Label(text: String) = Text(text, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)

@Composable
private fun Toggle(text: String, checked: Boolean, onChange: (Boolean) -> Unit) {
    Row(
        Modifier.fillMaxWidth().heightIn(min = 56.dp).semantics { role = Role.Switch }.clickable { onChange(!checked) },
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(text, style = MaterialTheme.typography.bodyLarge, modifier = Modifier.weight(1f))
        Text(if (checked) "켬 " else "끔 ", style = MaterialTheme.typography.bodySmall, color = if (checked) C.Primary else C.Text2)
        Switch(checked, onChange, colors = SwitchDefaults.colors(checkedTrackColor = C.Primary))
    }
}
