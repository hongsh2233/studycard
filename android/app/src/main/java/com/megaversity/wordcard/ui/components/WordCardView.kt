package com.megaversity.wordcard.ui.components

import androidx.compose.animation.AnimatedContent
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import coil.compose.AsyncImage
import com.megaversity.wordcard.app
import com.megaversity.wordcard.data.Card
import com.megaversity.wordcard.ui.theme.C
import com.megaversity.wordcard.ui.theme.LocalReduceMotion

/**
 * 단어 카드(설계서 8장) — 영단어가 화면의 주인공.
 * 앞면: 영단어 · 품사 · 미국/영국 발음 · 예문 빈칸 / 뒷면: 영한(뜻·예문·해석) · 영영(정의·예문) · 영한+영영
 * 카드 뒤집기 200ms, 모션 줄이기면 바로 바뀜(3.7).
 */
@Composable
fun WordCardView(card: Card, revealed: Boolean, player: AudioPlayer, modifier: Modifier = Modifier, onAudioError: () -> Unit = {}) {
    val reduce = LocalReduceMotion.current
    AppCard(modifier) {
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
            card.front.partOfSpeech?.let { Badge(it) }
            if (card.kind == "review") Badge("복습", C.Warning)
        }
        Spacer(Modifier.height(8.dp))
        Text(card.front.word, style = MaterialTheme.typography.displayLarge)
        card.front.pronunciationText?.let { Text(it, style = MaterialTheme.typography.bodySmall) }
        Spacer(Modifier.height(12.dp))
        PronunciationButtons(card.front.word, card.front.audioUs, card.front.audioUk, card.pronunciationMode, player, onAudioError, card.audioSource)
        AnimatedContent(
            targetState = revealed,
            transitionSpec = { if (reduce) fadeIn(tween(0)) togetherWith fadeOut(tween(0)) else fadeIn(tween(200)) togetherWith fadeOut(tween(150)) },
            label = "card",
        ) { show ->
            if (!show) {
                Column {
                    card.front.exampleBlank?.let {
                        Spacer(Modifier.height(20.dp))
                        Text(it, style = MaterialTheme.typography.bodyLarge)
                    }
                }
            } else {
                CardBackContent(card)
            }
        }
    }
}

@Composable
private fun CardBackContent(card: Card) {
    val ctx = LocalContext.current
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Spacer(Modifier.height(12.dp))
        HorizontalDivider(color = C.Border)
        Spacer(Modifier.height(4.dp))
        card.back.meaningKo?.let { Text(it, style = MaterialTheme.typography.titleLarge.copy(fontWeight = FontWeight.Bold)) }
        card.back.definitionEn?.let { Text(it, style = MaterialTheme.typography.titleMedium, color = if (card.back.meaningKo != null) C.Text2 else C.Text) }
        card.back.exampleEn?.let {
            Spacer(Modifier.height(4.dp))
            Text(it, style = MaterialTheme.typography.bodyLarge)
        }
        card.back.exampleKo?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = C.Text2) }
        // 이미지 없으면 영역 숨김(25장)
        card.back.imageUrl?.let {
            AsyncImage(
                model = ctx.app.session.fileUrl(it), contentDescription = "${card.front.word} 그림",
                contentScale = ContentScale.Fit,
                modifier = Modifier.fillMaxWidth().heightIn(max = 180.dp).clip(RoundedCornerShape(12.dp)),
            )
        }
    }
}
