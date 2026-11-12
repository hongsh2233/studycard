package com.megaversity.wordcard.ui.main

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.LifecycleResumeEffect
import com.megaversity.wordcard.ui.Load
import com.megaversity.wordcard.ui.LocalAppState
import com.megaversity.wordcard.ui.components.AppCard
import com.megaversity.wordcard.ui.components.EmptyBox
import com.megaversity.wordcard.ui.components.ErrorBox
import com.megaversity.wordcard.ui.components.Loading
import com.megaversity.wordcard.ui.components.PrimaryButton
import com.megaversity.wordcard.ui.components.ScreenTitle
import com.megaversity.wordcard.ui.rememberLoad
import com.megaversity.wordcard.ui.theme.C

/** 복습(9장) — 오늘 복습 예정 단어 + 틀린 단어(먼저). 복습 일정은 서버의 ReviewScheduler가 계산 */
@Composable
fun ReviewScreen(onStudy: (String, List<Long>) -> Unit) {
    val state = LocalAppState.current
    val loader = rememberLoad(Unit) { state.app.repo.due() }
    LifecycleResumeEffect(Unit) {
        loader.reload()
        onPauseOrDispose { }
    }
    when (val s = loader.state) {
        is Load.Loading -> Loading()
        is Load.Err -> ErrorBox(s.message, loader.reload)
        is Load.Ok -> {
            val due = s.value
            LazyColumn(Modifier.fillMaxSize().padding(horizontal = 22.dp), contentPadding = androidx.compose.foundation.layout.PaddingValues(vertical = 24.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
                item { ScreenTitle("복습") }
                if (due.count == 0) {
                    item { AppCard { EmptyBox("지금 복습할 단어가 없어요", "공부한 단어는 잊을 때쯤 여기에 다시 나타납니다.") } }
                } else {
                    item {
                        AppCard {
                            Text("오늘 복습할 단어", style = MaterialTheme.typography.bodySmall)
                            Text("${due.count}개", style = MaterialTheme.typography.displayLarge, color = C.Primary)
                            Text("틀린 단어부터 먼저 나와요.", style = MaterialTheme.typography.bodyMedium, color = C.Text2, modifier = Modifier.padding(bottom = 16.dp))
                            PrimaryButton("복습 시작", { onStudy("review", emptyList()) })
                        }
                    }
                    item {
                        AppCard {
                            due.words.forEachIndexed { i, w ->
                                if (i > 0) HorizontalDivider(color = C.Border)
                                Row(Modifier.fillMaxWidth().padding(vertical = 12.dp)) {
                                    Text(w.word, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                                    Text(w.meaningKo ?: "", style = MaterialTheme.typography.bodyMedium, color = C.Text2)
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}
