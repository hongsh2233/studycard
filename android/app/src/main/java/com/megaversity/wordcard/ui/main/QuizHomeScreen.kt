package com.megaversity.wordcard.ui.main

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import com.megaversity.wordcard.ui.components.AppCard
import com.megaversity.wordcard.ui.components.PrimaryButton
import com.megaversity.wordcard.ui.components.ScreenTitle
import com.megaversity.wordcard.ui.theme.C

/** 테스트(10장) — MVP 3종. 학습한 단어만 나오고, 틀린 단어는 바로 복습으로 */
@Composable
fun QuizHomeScreen(onQuiz: (String) -> Unit, onGoToday: () -> Unit) {
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 22.dp, vertical = 24.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
        ScreenTitle("테스트")
        Text("공부한 단어로 10문제씩 나와요. 틀린 단어는 바로 복습 목록에 들어갑니다.", style = MaterialTheme.typography.bodyMedium, color = C.Text2)
        listOf(
            Triple("choice", "뜻 맞추기", "영단어를 보고 4개 중 뜻 고르기"),
            Triple("spelling", "스펠링 쓰기", "한국어 뜻을 보고 영단어 쓰기"),
            Triple("blank", "문장 빈칸", "예문 빈칸에 들어갈 단어 고르기"),
        ).forEach { (type, title, sub) ->
            AppCard {
                Text(title, style = MaterialTheme.typography.titleLarge)
                Text(sub, style = MaterialTheme.typography.bodyMedium, color = C.Text2, modifier = Modifier.padding(bottom = 16.dp))
                PrimaryButton("시작", { onQuiz(type) })
            }
        }
    }
}
