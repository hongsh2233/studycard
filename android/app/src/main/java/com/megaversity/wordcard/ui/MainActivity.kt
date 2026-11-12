package com.megaversity.wordcard.ui

import android.content.Intent
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.megaversity.wordcard.app
import com.megaversity.wordcard.lock.LockScreen
import com.megaversity.wordcard.lock.LockSyncWorker
import com.megaversity.wordcard.reminder.ReminderWorker
import com.megaversity.wordcard.ui.auth.ForgotPasswordScreen
import com.megaversity.wordcard.ui.auth.LoginScreen
import com.megaversity.wordcard.ui.auth.SignupScreen
import com.megaversity.wordcard.ui.main.MainTabs
import com.megaversity.wordcard.ui.onboarding.OnboardingScreen
import com.megaversity.wordcard.ui.study.QuizScreen
import com.megaversity.wordcard.ui.study.StudyScreen
import com.megaversity.wordcard.ui.theme.C
import com.megaversity.wordcard.ui.theme.WordCardTheme

class MainActivity : ComponentActivity() {
    private var route by mutableStateOf<String?>(null)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        route = intent.getStringExtra(EXTRA_ROUTE)
        val state = AppState(app)
        app.api.onAuthLost = { msg -> runOnUiThread { app.session.clear(); state.signedOut(msg) } }
        LockScreen.ensureRunning(this)
        if (app.session.isLoggedIn) {
            LockSyncWorker.syncNow(this)
            ReminderWorker.schedule(this, app.session.preferences.notificationTime)
        }
        setContent {
            CompositionLocalProvider(LocalAppState provides state) {
                WordCardTheme(state.prefs.fontSize, state.prefs.reduceMotion) {
                    Box(Modifier.fillMaxSize().background(C.Background)) {
                        AppNav(route) { route = null }
                    }
                }
            }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        route = intent.getStringExtra(EXTRA_ROUTE)
    }

    companion object {
        /** 알림·잠금화면에서 열 때 갈 탭: today / settings */
        const val EXTRA_ROUTE = "route"
    }
}

/**
 * 화면 흐름(설계서 28장 신규 회원): 가입 → 약관 → 온보딩 → 과정 자동배정 → 오늘학습
 */
@Composable
private fun AppNav(deepRoute: String?, consumeDeepRoute: () -> Unit) {
    val state = LocalAppState.current
    val nav = rememberNavController()
    val user = state.user
    val start = remember { if (user == null) "login" else if (!user.onboarded) "onboarding" else "main" }

    // 로그인이 풀리면 로그인 화면으로
    LaunchedEffect(user) {
        if (user == null && nav.currentDestination?.route != "login") {
            nav.navigate("login") { popUpTo(0) }
        }
    }

    NavHost(nav, startDestination = start) {
        composable("login") {
            LoginScreen(
                onLoggedIn = { u -> nav.navigate(if (u.onboarded) "main" else "onboarding") { popUpTo(0) } },
                onSignup = { nav.navigate("signup") },
                onForgot = { nav.navigate("forgot") },
            )
        }
        composable("signup") { SignupScreen(onDone = { nav.navigate("onboarding") { popUpTo(0) } }, onBack = { nav.popBackStack() }) }
        composable("forgot") { ForgotPasswordScreen(onBack = { nav.popBackStack() }) }
        composable("onboarding") { OnboardingScreen(onDone = { nav.navigate("main") { popUpTo(0) } }) }
        composable("main") {
            MainTabs(
                deepRoute = deepRoute, consumeDeepRoute = consumeDeepRoute,
                onStudy = { mode, ids -> nav.navigate("study/$mode?ids=${ids.joinToString(",")}") },
                onQuiz = { type -> nav.navigate("quiz/$type") },
                onSignedOut = { nav.navigate("login") { popUpTo(0) } },
            )
        }
        composable(
            "study/{mode}?ids={ids}",
            arguments = listOf(navArgument("mode") { type = NavType.StringType }, navArgument("ids") { type = NavType.StringType; defaultValue = "" }),
        ) { entry ->
            val ids = entry.arguments?.getString("ids").orEmpty().split(",").mapNotNull { it.toLongOrNull() }
            StudyScreen(
                mode = entry.arguments?.getString("mode") ?: "today", wordIds = ids,
                onClose = { nav.popBackStack() },
                onExtraReview = { nav.navigate("study/extra") { popUpTo("main") } },
            )
        }
        composable("quiz/{type}") { entry -> QuizScreen(type = entry.arguments?.getString("type") ?: "choice", onClose = { nav.popBackStack() }) }
    }
}
