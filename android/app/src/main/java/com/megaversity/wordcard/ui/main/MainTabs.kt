package com.megaversity.wordcard.ui.main

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Edit
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Info
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Settings
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import com.megaversity.wordcard.data.Notice
import com.megaversity.wordcard.ui.LocalAppState
import com.megaversity.wordcard.ui.theme.C

private data class Tab(val key: String, val label: String, val icon: ImageVector)

private val TABS = listOf(
    Tab("today", "오늘학습", Icons.Filled.Home),
    Tab("review", "복습", Icons.Filled.Refresh),
    Tab("quiz", "테스트", Icons.Filled.Edit),
    Tab("stats", "통계", Icons.Filled.Info),
    Tab("settings", "설정", Icons.Filled.Settings),
)

/** 하단 탭(설계서 4.1) — 오늘학습 · 복습 · 테스트 · 통계 · 설정 */
@Composable
fun MainTabs(
    deepRoute: String?,
    consumeDeepRoute: () -> Unit,
    onStudy: (mode: String, ids: List<Long>) -> Unit,
    onQuiz: (String) -> Unit,
    onSignedOut: () -> Unit,
) {
    val state = LocalAppState.current
    var tab by rememberSaveable { mutableStateOf("today") }
    var popup by remember { mutableStateOf<Notice?>(null) }

    LaunchedEffect(deepRoute) {
        if (deepRoute != null && TABS.any { it.key == deepRoute }) tab = deepRoute
        consumeDeepRoute()
    }
    // 앱 실행 시 팝업 공지(21.1) — 한 번 닫은 건 다시 안 띄움
    LaunchedEffect(Unit) {
        val dismissed = state.app.session.dismissedNotices
        popup = runCatching { state.app.repo.notices() }.getOrNull()?.firstOrNull { it.isPopup && it.id.toString() !in dismissed }
    }

    Scaffold(
        containerColor = C.Background,
        bottomBar = {
            NavigationBar(containerColor = C.Surface) {
                TABS.forEach { t ->
                    NavigationBarItem(
                        selected = tab == t.key, onClick = { tab = t.key },
                        icon = { Icon(t.icon, contentDescription = null) },
                        label = { Text(t.label, style = MaterialTheme.typography.bodySmall, fontWeight = if (tab == t.key) FontWeight.Bold else FontWeight.Normal) },
                        colors = NavigationBarItemDefaults.colors(selectedIconColor = C.Primary, selectedTextColor = C.Primary, indicatorColor = C.PrimarySoft, unselectedIconColor = C.Text2, unselectedTextColor = C.Text2),
                    )
                }
            }
        },
    ) { padding ->
        Box(Modifier.fillMaxSize().padding(padding)) {
            when (tab) {
                "today" -> TodayScreen(onStudy = onStudy)
                "review" -> ReviewScreen(onStudy = onStudy)
                "quiz" -> QuizHomeScreen(onQuiz = onQuiz, onGoToday = { tab = "today" })
                "stats" -> StatsScreen(onStudy = onStudy)
                "settings" -> SettingsScreen(onSignedOut = onSignedOut)
            }
        }
    }

    popup?.let { n ->
        AlertDialog(
            onDismissRequest = { popup = null },
            title = { Text(n.title, style = MaterialTheme.typography.titleLarge) },
            text = { Text(n.body, style = MaterialTheme.typography.bodyLarge) },
            confirmButton = { TextButton(onClick = { popup = null }) { Text("확인", color = C.Primary) } },
            dismissButton = {
                TextButton(onClick = {
                    state.app.session.dismissedNotices = state.app.session.dismissedNotices + n.id.toString()
                    popup = null
                }) { Text("다시 보지 않기", color = C.Text2) }
            },
        )
    }
}
