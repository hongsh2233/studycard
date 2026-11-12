package com.megaversity.wordcard.ui.main

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.LifecycleResumeEffect
import com.megaversity.wordcard.data.StatsToday
import com.megaversity.wordcard.data.StatsWeek
import com.megaversity.wordcard.data.WeakWord
import com.megaversity.wordcard.ui.Load
import com.megaversity.wordcard.ui.LocalAppState
import com.megaversity.wordcard.ui.components.AppCard
import com.megaversity.wordcard.ui.components.ErrorBox
import com.megaversity.wordcard.ui.components.Loading
import com.megaversity.wordcard.ui.components.ScreenTitle
import com.megaversity.wordcard.ui.components.SecondaryButton
import com.megaversity.wordcard.ui.rememberLoad
import com.megaversity.wordcard.ui.theme.C
import java.time.LocalDate

private data class AllStats(val today: StatsToday, val week: StatsWeek, val weak: List<WeakWord>)

/** 통계(11장) — 복잡한 그래프 없이 큰 숫자 + 주간 7칸 bar + 지난주 대비 + 약점 단어(눌러서 다시 학습) */
@Composable
fun StatsScreen(onStudy: (String, List<Long>) -> Unit) {
    val repo = LocalAppState.current.app.repo
    val loader = rememberLoad(Unit) { AllStats(repo.statsToday(), repo.statsWeek(), repo.weakWords()) }
    LifecycleResumeEffect(Unit) {
        loader.reload()
        onPauseOrDispose { }
    }
    when (val s = loader.state) {
        is Load.Loading -> Loading()
        is Load.Err -> ErrorBox(s.message, loader.reload)
        is Load.Ok -> Content(s.value, onStudy)
    }
}

@Composable
private fun Content(st: AllStats, onStudy: (String, List<Long>) -> Unit) {
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 22.dp, vertical = 24.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
        ScreenTitle("통계")
        Text("오늘", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Big("학습", "${st.today.learned + st.today.reviewed}", Modifier.weight(1f))
            Big("정답률", st.today.accuracy?.let { "$it%" } ?: "-", Modifier.weight(1f))
        }
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Big("복습", "${st.today.reviewed}", Modifier.weight(1f))
            Big("학습시간", "${st.today.studySeconds / 60}분", Modifier.weight(1f))
        }

        Text("이번 주", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, modifier = Modifier.padding(top = 8.dp))
        AppCard {
            val max = (st.week.days.maxOfOrNull { it.words } ?: 0).coerceAtLeast(1)
            Row(Modifier.fillMaxWidth().height(140.dp), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.Bottom) {
                st.week.days.forEach { d ->
                    val day = runCatching { LocalDate.parse(d.date).dayOfWeek.getDisplayName(java.time.format.TextStyle.SHORT, java.util.Locale.KOREAN) }.getOrDefault("")
                    Column(Modifier.weight(1f).fillMaxHeight().semantics { contentDescription = "$day ${d.words}단어" }, horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Bottom) {
                        Text("${d.words}", style = MaterialTheme.typography.bodySmall)
                        Box(Modifier.fillMaxWidth().height((90 * d.words / max).coerceAtLeast(4).dp).clip(RoundedCornerShape(6.dp)).background(if (d.words > 0) C.Primary else C.Border))
                        Text(day, style = MaterialTheme.typography.bodySmall)
                    }
                }
            }
        }
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Big("학습일수", "${st.week.studyDays}일", Modifier.weight(1f))
            Big("총 단어", "${st.week.totalWords}", Modifier.weight(1f), delta(st.week.vsLastWeek.words, "개"))
        }
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Big("평균 정답률", st.week.accuracy?.let { "$it%" } ?: "-", Modifier.weight(1f), st.week.vsLastWeek.accuracy?.let { delta(it, "%p") })
            Big("연속학습", "${st.week.streakDays}일", Modifier.weight(1f), "최장 ${st.week.longestStreakDays}일")
        }

        Text("약점 단어", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, modifier = Modifier.padding(top = 8.dp))
        AppCard {
            if (st.weak.isEmpty()) Text("아직 틀린 단어가 없어요.", style = MaterialTheme.typography.bodyMedium, color = C.Text2)
            st.weak.forEachIndexed { i, w ->
                if (i > 0) HorizontalDivider(color = C.Border)
                Row(Modifier.fillMaxWidth().heightIn(min = 52.dp).clickable { onStudy("words", listOf(w.id)) }.padding(vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(w.word, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                        Text(w.meaningKo ?: "", style = MaterialTheme.typography.bodySmall)
                    }
                    Text("오답 ${w.wrongRate}%", color = C.Error, style = MaterialTheme.typography.bodyMedium)
                }
            }
            if (st.weak.isNotEmpty()) {
                androidx.compose.foundation.layout.Spacer(Modifier.height(12.dp))
                SecondaryButton("약점 단어 다시 학습", { onStudy("words", st.weak.map { it.id }) })
            }
        }
    }
}

private fun delta(v: Int, unit: String) = when {
    v > 0 -> "지난주보다 ▲$v$unit"
    v < 0 -> "지난주보다 ▼${-v}$unit"
    else -> "지난주와 같음"
}

@Composable
private fun Big(label: String, value: String, modifier: Modifier, sub: String? = null) {
    AppCard(modifier) {
        Text(label, style = MaterialTheme.typography.bodySmall)
        Text(value, style = MaterialTheme.typography.headlineMedium)
        sub?.let { Text(it, style = MaterialTheme.typography.bodySmall) }
    }
}
