package com.megaversity.wordcard.ui.auth

import androidx.compose.foundation.Image
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.megaversity.wordcard.BuildConfig
import com.megaversity.wordcard.R
import com.megaversity.wordcard.data.AppUser
import com.megaversity.wordcard.ui.LocalAppState
import com.megaversity.wordcard.ui.components.PrimaryButton
import com.megaversity.wordcard.ui.components.SecondaryButton
import com.megaversity.wordcard.ui.userMessage
import com.megaversity.wordcard.ui.theme.C
import kotlinx.coroutines.launch

@Composable
private fun AuthFrame(title: String, content: @Composable () -> Unit) {
    Column(
        Modifier.fillMaxSize().safeDrawingPadding().imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 24.dp, vertical = 24.dp),
        verticalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        Image(painterResource(R.drawable.logo_full), contentDescription = "메가버시티 MEGAVERSITY", modifier = Modifier.height(44.dp).padding(top = 8.dp))
        Text(title, style = MaterialTheme.typography.headlineMedium)
        content()
    }
}

@Composable
fun Field(label: String, value: String, onChange: (String) -> Unit, password: Boolean = false, keyboard: KeyboardType = KeyboardType.Text, error: String? = null) {
    OutlinedTextField(
        value = value, onValueChange = onChange, label = { Text(label) }, singleLine = true,
        textStyle = MaterialTheme.typography.bodyLarge,
        visualTransformation = if (password) PasswordVisualTransformation() else androidx.compose.ui.text.input.VisualTransformation.None,
        keyboardOptions = KeyboardOptions(keyboardType = if (password) KeyboardType.Password else keyboard),
        isError = error != null, supportingText = error?.let { { Text(it) } },
        modifier = Modifier.fillMaxWidth().heightIn(min = 60.dp),
    )
}

@Composable
fun CheckRow(text: String, checked: Boolean, onChange: (Boolean) -> Unit) {
    Row(
        Modifier.fillMaxWidth().heightIn(min = 48.dp).semantics { role = Role.Checkbox }.clickable { onChange(!checked) },
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Checkbox(checked, onChange, colors = CheckboxDefaults.colors(checkedColor = C.Primary))
        Text(text, style = MaterialTheme.typography.bodyMedium)
    }
}

/** 로그인(5.4) — 이메일/비밀번호 · 자동 로그인 · 비밀번호 찾기 */
@Composable
fun LoginScreen(onLoggedIn: (AppUser) -> Unit, onSignup: () -> Unit, onForgot: () -> Unit) {
    val state = LocalAppState.current
    val scope = rememberCoroutineScope()
    var email by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var remember by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf(state.authMessage) }
    var busy by remember { mutableStateOf(false) }
    var server by remember { mutableStateOf(state.app.session.baseUrl) }

    AuthFrame("로그인") {
        Field("이메일", email, { email = it }, keyboard = KeyboardType.Email)
        Field("비밀번호", password, { password = it }, password = true)
        CheckRow("자동 로그인", remember) { remember = it }
        error?.let { Text("⚠ $it", color = C.Error, style = MaterialTheme.typography.bodyMedium) }
        PrimaryButton("로그인", {
            busy = true
            error = null
            scope.launch {
                runCatching { state.app.repo.login(email, password, remember) }
                    .onSuccess { u -> state.signedIn(u); runCatching { state.updatePrefs(state.app.repo.preferences()) }; onLoggedIn(u) }
                    .onFailure { error = it.userMessage() }
                busy = false
            }
        }, enabled = email.isNotBlank() && password.isNotBlank(), loading = busy)
        SecondaryButton("회원가입", onSignup)
        TextButton(onClick = onForgot, modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp)) { Text("비밀번호를 잊으셨나요?", color = C.Text2) }
        if (BuildConfig.DEBUG) {
            Spacer(Modifier.height(16.dp))
            Text("개발용 서버 주소", style = MaterialTheme.typography.bodySmall)
            Field("API 주소", server, { server = it; state.app.session.baseUrl = it })
        }
    }
}

/** 이메일 가입(5.2) — 닉네임 · 이메일 · 비밀번호 · 비밀번호 확인 + [필수] 이용약관 · [필수] 개인정보 처리방침 */
@Composable
fun SignupScreen(onDone: () -> Unit, onBack: () -> Unit) {
    val state = LocalAppState.current
    val scope = rememberCoroutineScope()
    var nickname by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf("") }
    var terms by remember { mutableStateOf(false) }
    var privacy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }
    val mismatch = confirm.isNotEmpty() && confirm != password

    AuthFrame("회원가입") {
        Field("닉네임", nickname, { nickname = it })
        Field("이메일", email, { email = it }, keyboard = KeyboardType.Email)
        Field("비밀번호 (8자 이상)", password, { password = it }, password = true)
        Field("비밀번호 확인", confirm, { confirm = it }, password = true, error = if (mismatch) "비밀번호가 같지 않습니다." else null)
        CheckRow("전체 동의", terms && privacy) { terms = it; privacy = it }
        CheckRow("[필수] 이용약관 동의", terms) { terms = it }
        CheckRow("[필수] 개인정보 처리방침 동의", privacy) { privacy = it }
        error?.let { Text("⚠ $it", color = C.Error, style = MaterialTheme.typography.bodyMedium) }
        PrimaryButton("가입하기", {
            busy = true
            error = null
            scope.launch {
                runCatching { state.app.repo.signup(email, password, confirm, nickname) }
                    .onSuccess { u -> state.signedIn(u); onDone() }
                    .onFailure { error = it.userMessage() }
                busy = false
            }
        }, enabled = nickname.length >= 2 && email.isNotBlank() && password.length >= 8 && !mismatch && confirm.isNotEmpty() && terms && privacy, loading = busy)
        SecondaryButton("로그인으로 돌아가기", onBack)
    }
}

/** 비밀번호 찾기(5.4) — 이메일 재설정 링크 */
@Composable
fun ForgotPasswordScreen(onBack: () -> Unit) {
    val state = LocalAppState.current
    val scope = rememberCoroutineScope()
    var email by remember { mutableStateOf("") }
    var message by remember { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }

    AuthFrame("비밀번호 찾기") {
        Text("가입한 이메일로 비밀번호 재설정 링크를 보내 드립니다.", style = MaterialTheme.typography.bodyMedium, color = C.Text2)
        Field("이메일", email, { email = it }, keyboard = KeyboardType.Email)
        message?.let { Text(it, color = C.Success, style = MaterialTheme.typography.bodyMedium, textAlign = TextAlign.Start) }
        PrimaryButton("재설정 링크 받기", {
            busy = true
            scope.launch {
                message = runCatching { state.app.repo.forgotPassword(email) }.fold({ it }, { "⚠ " + it.userMessage() })
                busy = false
            }
        }, enabled = email.contains("@"), loading = busy)
        SecondaryButton("돌아가기", onBack)
    }
}
