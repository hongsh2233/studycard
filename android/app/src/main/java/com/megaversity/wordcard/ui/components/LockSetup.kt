package com.megaversity.wordcard.ui.components

import android.Manifest
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.Composable
import androidx.compose.ui.platform.LocalContext
import com.megaversity.wordcard.lock.LockScreen

/**
 * 잠금화면 카드 켜기 흐름 — ① 알림 권한(13+, 켜져 있음 표시용) ② "다른 앱 위에 표시" 허용(사용자가 설정에서 직접) ③ 켜기.
 * 반환값을 부르면 흐름을 시작하고, 끝나면 onResult(켜졌는지).
 */
@Composable
fun rememberLockEnabler(onResult: (Boolean) -> Unit): () -> Unit {
    val ctx = LocalContext.current
    val overlay = rememberLauncherForActivityResult(ActivityResultContracts.StartActivityForResult()) {
        if (LockScreen.canShowOverLock(ctx)) {
            LockScreen.enable(ctx)
            onResult(true)
        } else onResult(false)
    }
    val notify = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) {
        if (LockScreen.canShowOverLock(ctx)) {
            LockScreen.enable(ctx)
            onResult(true)
        } else overlay.launch(LockScreen.overlaySettingsIntent(ctx))
    }
    return {
        if (Build.VERSION.SDK_INT >= 33) notify.launch(Manifest.permission.POST_NOTIFICATIONS)
        else if (LockScreen.canShowOverLock(ctx)) { LockScreen.enable(ctx); onResult(true) }
        else overlay.launch(LockScreen.overlaySettingsIntent(ctx))
    }
}

/** 학습 알림용 알림 권한(13+) */
@Composable
fun rememberNotificationPermission(onResult: (Boolean) -> Unit = {}): () -> Unit {
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { onResult(it) }
    return { if (Build.VERSION.SDK_INT >= 33) launcher.launch(Manifest.permission.POST_NOTIFICATIONS) else onResult(true) }
}
