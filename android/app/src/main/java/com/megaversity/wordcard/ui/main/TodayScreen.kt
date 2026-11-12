package com.megaversity.wordcard.ui.main

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.LifecycleResumeEffect
import com.megaversity.wordcard.data.Today
import com.megaversity.wordcard.ui.Load
import com.megaversity.wordcard.ui.LocalAppState
import com.megaversity.wordcard.ui.components.AppCard
import com.megaversity.wordcard.ui.components.EmptyBox
import com.megaversity.wordcard.ui.components.ErrorBox
import com.megaversity.wordcard.ui.components.Loading
import com.megaversity.wordcard.ui.components.PrimaryButton
import com.megaversity.wordcard.ui.components.SecondaryButton
import com.megaversity.wordcard.ui.rememberLoad
import com.megaversity.wordcard.ui.theme.C

/**
 * 오늘학습 홈(설계서 7장) — 가장 중요한 행동 하나만 크게.
 * 인사 · 연속학습 / 오늘 목표 3/10 · 진행률 · 남은 예상시간 · CTA 1개 / 보조 정보는 작게.
 */
@Composable
fun TodayScreen(onStudy: (String, List<Long>) -> Unit) {
    val state = LocalAppState.current
    val loader = rememberLoad(Unit) { state.app.repo.today() }
    LifecycleResumeEffect(Unit) {
        loader.reload()
        onPauseOrDispose { }
    }
    when (val s = loader.state) {
        is Load.Loading -> Loading()
        is Load.Err -> ErrorBox(s.message, loader.reload)
        is Load.Ok -> TodayContent(s.value, onStudy)
    }
}

@Composable
private fun TodayContent(t: Today, onStudy: (String, List<Long>) -> Unit) {
    val name = LocalAppState.current.user?.nickname
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 22.dp, vertical = 24.dp), verticalArrangement = Arrangement.spacedBy(20.dp)) {
        Column {
            Text("오늘학습", style = MaterialTheme.typography.bodySmall)
            Text(if (t.state == "completed") "오늘도 해냈어요${name?.let { ", ${it}님" } ?: ""}!" else "오늘도 5분만 해볼까요?", style = MaterialTheme.typography.headlineMedium)
            if (t.streakDays > 0) Text("🔥 ${t.streakDays}일 연속", style = MaterialTheme.typography.titleMedium, color = C.Warning)
        }

        if (t.state != "completed" && t.remainingWords == 0 && t.done == 0) {
            AppCard { EmptyBox("오늘 학습할 단어가 아직 없어요", "단어가 준비되면 여기에 나타납니다. 잠시 후 다시 확인해 주세요.") }
            return@Column
        }

        AppCard {
            Text("오늘 목표", style = MaterialTheme.typography.bodySmall)
            Row(verticalAlignment = androidx.compose.ui.Alignment.Bottom) {
                Text("${t.done}", style = MaterialTheme.typography.displayLarge, color = C.Primary)
                Text(" / ${t.goal}", style = MaterialTheme.typography.titleLarge, color = C.Text2)
            }
            LinearProgressIndicator(
                progress = { (t.done.toFloat() / t.goal.coerceAtLeast(1)).coerceIn(0f, 1f) },
                color = if (t.state == "completed") C.Success else C.Primary, trackColor = C.PrimarySoft,
                modifier = Modifier.fillMaxWidth().height(10.dp).padding(vertical = 0.dp),
            )
            Text(
                if (t.state == "completed") "✓ 오늘 목표를 다 했어요" else "약 ${t.remainingMinutes}분 남음",
                style = MaterialTheme.typography.bodyMedium, color = if (t.state == "completed") C.Success else C.Text2, modifier = Modifier.padding(top = 8.dp),
            )
            androidx.compose.foundation.layout.Spacer(Modifier.height(20.dp))
            if (t.state == "completed") {
                PrimaryButton("오늘 학습 완료", {}, enabled = false)
                if (t.extraReviewAvailable > 0) {
                    androidx.compose.foundation.layout.Spacer(Modifier.height(12.dp))
                    SecondaryButton("복습 ${t.extraReviewAvailable}개 더 하기", { onStudy("extra", emptyList()) })
                }
            } else {
                // 학습 전: 오늘 학습 시작 / 진행 중: 이어하기
                PrimaryButton(if (t.state == "in_progress") "이어하기" else "오늘 학습 시작", { onStudy("today", emptyList()) })
                Text("복습 ${t.reviewDue}개 · 새 단어 ${t.newWords}개", style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(top = 8.dp))
            }
        }

        // 상황별 노출 — 지금 시간대·날씨·계절·명절에 어울리는 단어(눌러서 바로 학습)
        if (t.contextWords.isNotEmpty()) {
            AppCard {
                Text("지금 어울리는 단어", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                t.context?.let { c ->
                    val weather = c.weather?.let { " · ${it.regionName} ${it.temperature.toInt()}℃" } ?: ""
                    Text(c.labels.joinToString(" · ") + weather, style = MaterialTheme.typography.bodySmall)
                }
                t.contextWords.forEach { w ->
                    Row(
                        Modifier.fillMaxWidth().heightIn(min = 56.dp).clickable { onStudy("words", listOf(w.id)) }.padding(vertical = 8.dp),
                        verticalAlignment = androidx.compose.ui.Alignment.CenterVertically,
                    ) {
                        Column(Modifier.weight(1f)) {
                            Text(w.word, style = MaterialTheme.typography.titleLarge)
                            Text(w.meaningKo ?: "", style = MaterialTheme.typography.bodyMedium, color = C.Text2)
                        }
                        com.megaversity.wordcard.ui.components.Badge(w.reason, C.Primary, C.PrimarySoft)
                    }
                }
                Text("눌러서 바로 익혀 보세요.", style = MaterialTheme.typography.bodySmall)
            }
        }

        // 보조 정보 — 작게, 그래프 없이
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Small("오늘 복습 예정", "${t.reviewDue}개", Modifier.weight(1f))
            Small("어제 정답률", t.yesterdayAccuracy?.let { "$it%" } ?: "-", Modifier.weight(1f))
        }
    }
}

@Composable
private fun Small(label: String, value: String, modifier: Modifier) {
    AppCard(modifier) {
        Text(label, style = MaterialTheme.typography.bodySmall)
        Text(value, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
    }
}
