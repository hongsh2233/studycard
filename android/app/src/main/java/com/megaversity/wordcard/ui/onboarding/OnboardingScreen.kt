package com.megaversity.wordcard.ui.onboarding

import android.app.TimePickerDialog
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import com.megaversity.wordcard.data.Preferences
import com.megaversity.wordcard.reminder.ReminderWorker
import com.megaversity.wordcard.ui.Load
import com.megaversity.wordcard.ui.LocalAppState
import com.megaversity.wordcard.ui.components.ChoiceCard
import com.megaversity.wordcard.ui.components.ErrorBox
import com.megaversity.wordcard.ui.components.Loading
import com.megaversity.wordcard.ui.components.PrimaryButton
import com.megaversity.wordcard.ui.components.SecondaryButton
import com.megaversity.wordcard.ui.components.rememberLockEnabler
import com.megaversity.wordcard.ui.components.rememberNotificationPermission
import com.megaversity.wordcard.ui.rememberLoad
import com.megaversity.wordcard.ui.theme.C
import com.megaversity.wordcard.ui.userMessage
import kotlinx.coroutines.launch

private val PURPOSES = listOf("travel" to "여행 영어", "daily" to "생활 영어", "hobby" to "취미", "exam" to "시험 준비", "brain" to "두뇌 운동", "etc" to "기타")
private val LEVELS = listOf("beginner" to "완전 초보", "elementary" to "초급", "intermediate" to "중급", "advanced" to "상급", "unknown" to "잘 모르겠어요")
private val DEF_MODES = listOf("ko" to "영한", "en" to "영영", "ko_en" to "영한 + 영영")
private val PRON_MODES = listOf("us" to "미국식", "uk" to "영국식", "both" to "둘 다")

/**
 * 최초 온보딩(설계서 6장) — 질문 1개 / 화면 1개, 큰 선택 카드, 건너뛰기 최소화.
 * 목적 → 수준 → 하루 목표 → 뜻 표시 → 발음 → 알림 → 잠금화면 카드 → 완료 시 과정 자동배정 → 바로 오늘학습.
 */
@Composable
fun OnboardingScreen(onDone: () -> Unit) {
    val state = LocalAppState.current
    val loader = rememberLoad(Unit) { state.app.repo.preferences() }
    when (val s = loader.state) {
        is Load.Loading -> Loading()
        is Load.Err -> ErrorBox(s.message, loader.reload)
        is Load.Ok -> Steps(s.value, onDone)
    }
}

@Composable
private fun Steps(initial: Preferences, onDone: () -> Unit) {
    val state = LocalAppState.current
    val ctx = LocalContext.current
    val scope = rememberCoroutineScope()
    var step by remember { mutableIntStateOf(0) }
    var purpose by remember { mutableStateOf<String?>(null) }
    var level by remember { mutableStateOf<String?>(null) }
    var goal by remember { mutableIntStateOf(10) }
    var defMode by remember { mutableStateOf(initial.definitionMode) }
    var pron by remember { mutableStateOf(initial.pronunciationMode) }
    var time by remember { mutableStateOf<String?>("20:00") }
    var lockOn by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val askNotify = rememberNotificationPermission()
    val enableLock = rememberLockEnabler { lockOn = it }

    val total = 7
    BackHandler(enabled = step > 0) { step-- }

    fun finish() {
        busy = true
        error = null
        scope.launch {
            runCatching {
                state.app.repo.onboarding(buildMap {
                    put("purpose", purpose); put("level", level); put("daily_goal", goal)
                    if (initial.canChangeDefinitionMode) put("definition_mode", defMode)
                    if (initial.canChangePronunciationMode) put("pronunciation_mode", pron)
                    put("notification_time", time); put("lock_screen_enabled", lockOn)
                })
            }.onSuccess {
                state.signedIn(it.user)
                state.updatePrefs(it.preferences)
                ReminderWorker.schedule(ctx, time)
                if (lockOn) com.megaversity.wordcard.lock.LockSyncWorker.syncNow(ctx)
                onDone()
            }.onFailure { error = it.userMessage() }
            busy = false
        }
    }

    Column(Modifier.fillMaxSize().safeDrawingPadding().padding(horizontal = 24.dp, vertical = 16.dp)) {
        LinearProgressIndicator(progress = { (step + 1f) / total }, color = C.Primary, trackColor = C.PrimarySoft, modifier = Modifier.fillMaxWidth())
        Text("${step + 1} / $total", style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(top = 8.dp))
        Spacer(Modifier.height(16.dp))
        Column(Modifier.weight(1f).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            when (step) {
                0 -> {
                    Q("영어를 왜 배우고 싶으세요?")
                    PURPOSES.forEach { (k, v) -> ChoiceCard(v, purpose == k, { purpose = k; step++ }) }
                }
                1 -> {
                    Q("지금 영어 실력은 어느 정도인가요?")
                    LEVELS.forEach { (k, v) -> ChoiceCard(v, level == k, { level = k; step++ }, sub = if (k == "unknown") "가장 쉬운 단계부터 시작해요" else null) }
                }
                2 -> {
                    Q("하루에 몇 단어씩 할까요?")
                    listOf(10 to "약 5분", 20 to "약 10분", 30 to "약 15분").forEach { (n, t) ->
                        ChoiceCard("${n}단어", goal == n, { goal = n; step++ }, sub = t + if (n == 10) " · 추천" else "")
                    }
                }
                3 -> {
                    Q("뜻은 어떻게 볼까요?")
                    if (!initial.canChangeDefinitionMode) Text("관리자 설정으로 정해져 있어 바꿀 수 없습니다.", color = C.Text2, style = MaterialTheme.typography.bodyMedium)
                    DEF_MODES.forEach { (k, v) ->
                        ChoiceCard(v, defMode == k, { defMode = k; step++ }, enabled = initial.canChangeDefinitionMode,
                            sub = mapOf("ko" to "한국어 뜻", "en" to "쉬운 영어 정의", "ko_en" to "둘 다")[k])
                    }
                    if (!initial.canChangeDefinitionMode) PrimaryButton("다음", { step++ })
                }
                4 -> {
                    Q("어떤 발음으로 들을까요?")
                    if (!initial.canChangePronunciationMode) Text("관리자 설정으로 정해져 있어 바꿀 수 없습니다.", color = C.Text2, style = MaterialTheme.typography.bodyMedium)
                    PRON_MODES.forEach { (k, v) -> ChoiceCard(v, pron == k, { pron = k; step++ }, enabled = initial.canChangePronunciationMode) }
                    if (!initial.canChangePronunciationMode) PrimaryButton("다음", { step++ })
                }
                5 -> {
                    Q("매일 몇 시에 알려 드릴까요?")
                    ChoiceCard(time ?: "알림 받지 않기", time != null, {
                        val (h, m) = (time ?: "20:00").split(":").map { it.toInt() }
                        TimePickerDialog(ctx, { _, hh, mm -> time = "%02d:%02d".format(hh, mm) }, h, m, false).show()
                    }, sub = "눌러서 시간 바꾸기")
                    PrimaryButton("이 시간에 알림 받기", { askNotify(); if (time == null) time = "20:00"; step++ })
                    SecondaryButton("건너뛰기", { time = null; step++ })
                }
                6 -> {
                    Q("잠금화면에서 단어를 볼까요?")
                    Text("휴대폰 화면을 켤 때마다 단어 카드가 나옵니다. 뜻을 보고 ‘알아요/몰라요’만 누르면 복습 일정이 자동으로 맞춰져요. 잠금 해제를 막지 않고, 광고도 없으며, 설정에서 언제든 끌 수 있어요.",
                        style = MaterialTheme.typography.bodyLarge)
                    Text("켜려면 ‘다른 앱 위에 표시’ 허용이 필요합니다. 설정 화면이 열리면 ‘영단어 스터디 카드’를 켜고 돌아오세요.", style = MaterialTheme.typography.bodyMedium, color = C.Text2)
                    if (lockOn) Text("✓ 잠금화면 카드를 켰어요.", color = C.Success, style = MaterialTheme.typography.titleMedium)
                    else PrimaryButton("잠금화면 카드 켜기", enableLock)
                    error?.let { ErrorBox(it) }
                    PrimaryButton(if (lockOn) "시작하기" else "나중에 하고 시작하기", { finish() }, loading = busy)
                }
            }
        }
        if (step in 0..1 || step == 2) Text("하나를 고르면 다음으로 넘어가요.", style = MaterialTheme.typography.bodySmall)
    }
}

@Composable
private fun Q(text: String) = Text(text, style = MaterialTheme.typography.headlineMedium, modifier = Modifier.padding(bottom = 8.dp))
