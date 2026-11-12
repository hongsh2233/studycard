package com.megaversity.wordcard.ui.theme

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Typography
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.sp

// 설계서 3.3 컬러 토큰
object C {
    val Background = Color(0xFFF7F6F1)
    val Surface = Color(0xFFFFFFFF)
    val Primary = Color(0xFF176B68)
    val PrimaryDark = Color(0xFF0E4E4B)
    val PrimarySoft = Color(0xFFE3EFEE)
    val Text = Color(0xFF18212B)
    val Text2 = Color(0xFF65717D)
    val Border = Color(0xFFDDE2E6)
    val Success = Color(0xFF2E7D5B)
    val SuccessSoft = Color(0xFFE5F2EC)
    val Warning = Color(0xFFB7791F)
    val Error = Color(0xFFB54747)
    val ErrorSoft = Color(0xFFF8E7E7)
    val Info = Color(0xFF3C6EAA)
}

/** 모션 줄이기(3.7 · 12.4) */
val LocalReduceMotion = staticCompositionLocalOf { false }

/** 3.4 타이포 — 큰 영단어 34~40 · 화면 제목 26~30 · 주요 뜻 22~26 · 본문 18~20 · 보조 16 이상 */
private val Type = Typography(
    displayLarge = TextStyle(fontSize = 38.sp, fontWeight = FontWeight.Bold, lineHeight = 46.sp, color = C.Text),
    headlineMedium = TextStyle(fontSize = 28.sp, fontWeight = FontWeight.Bold, lineHeight = 36.sp, color = C.Text),
    titleLarge = TextStyle(fontSize = 24.sp, fontWeight = FontWeight.Bold, lineHeight = 32.sp, color = C.Text),
    titleMedium = TextStyle(fontSize = 20.sp, fontWeight = FontWeight.Medium, lineHeight = 28.sp, color = C.Text),
    bodyLarge = TextStyle(fontSize = 19.sp, lineHeight = 28.sp, color = C.Text),
    bodyMedium = TextStyle(fontSize = 17.sp, lineHeight = 25.sp, color = C.Text),
    bodySmall = TextStyle(fontSize = 16.sp, lineHeight = 22.sp, color = C.Text2),
    labelLarge = TextStyle(fontSize = 19.sp, fontWeight = FontWeight.Medium),
)

/** 글자 크기: 보통 1.0 · 크게 1.15 · 아주 크게 1.3 (기기 글자 크기 위에 곱함) */
fun fontScaleOf(size: String) = when (size) { "large" -> 1.15f; "xlarge" -> 1.3f; else -> 1f }

@Composable
fun WordCardTheme(fontSize: String = "normal", reduceMotion: Boolean = false, content: @Composable () -> Unit) {
    val density = LocalDensity.current
    CompositionLocalProvider(
        LocalDensity provides Density(density.density, density.fontScale * fontScaleOf(fontSize)),
        LocalReduceMotion provides reduceMotion,
    ) {
        MaterialTheme(
            colorScheme = lightColorScheme(
                primary = C.Primary, onPrimary = Color.White, background = C.Background, surface = C.Surface,
                onBackground = C.Text, onSurface = C.Text, error = C.Error, outline = C.Border, secondary = C.Text2,
                primaryContainer = C.PrimarySoft, onPrimaryContainer = C.PrimaryDark, surfaceVariant = C.Background,
            ),
            typography = Type,
            content = content,
        )
    }
}
