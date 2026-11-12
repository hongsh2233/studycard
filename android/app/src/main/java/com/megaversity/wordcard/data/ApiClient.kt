package com.megaversity.wordcard.data

import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.jsonArray
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import okhttp3.Call
import okhttp3.Callback
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import okhttp3.Response
import java.io.IOException
import java.util.concurrent.TimeUnit
import kotlin.coroutines.resume
import kotlin.coroutines.resumeWithException

val AppJson = Json {
    ignoreUnknownKeys = true
    explicitNulls = false
    coerceInputValues = true
    encodeDefaults = true
}

/** 서버가 준 오류 — message는 그대로 화면에 보여 줄 수 있는 한국어 */
class ApiException(message: String, val status: Int, val fieldErrors: Map<String, String> = emptyMap()) : Exception(message) {
    val isAuth get() = status == 401
    val isBlocked get() = status == 403
}

/** 라라벨 /api/v1 호출. 토큰은 Authorization: Bearer. */
class ApiClient(private val session: SessionStore) {
    private val http = OkHttpClient.Builder()
        .connectTimeout(10, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .build()

    /** 인증이 풀렸을 때(401·정지) 앱이 로그인 화면으로 가도록 */
    var onAuthLost: ((String) -> Unit)? = null

    suspend fun get(path: String): String = send(Request.Builder().url(url(path)).get())

    suspend fun post(path: String, body: String = "{}"): String = send(Request.Builder().url(url(path)).post(body.toRequestBody(JSON)))

    suspend fun put(path: String, body: String): String = send(Request.Builder().url(url(path)).put(body.toRequestBody(JSON)))

    suspend fun delete(path: String): String = send(Request.Builder().url(url(path)).delete())

    private fun url(path: String) = session.baseUrl.trimEnd('/') + "/" + path.trimStart('/')

    private suspend fun send(builder: Request.Builder): String {
        builder.header("Accept", "application/json")
        session.token?.let { builder.header("Authorization", "Bearer $it") }
        val response = try {
            http.newCall(builder.build()).await()
        } catch (e: IOException) {
            throw ApiException("서버에 연결할 수 없습니다. 인터넷 연결을 확인해 주세요.", 0)
        }
        response.use { res ->
            val text = res.body?.string().orEmpty()
            if (res.isSuccessful) return text
            val parsed = runCatching { AppJson.parseToJsonElement(text).jsonObject }.getOrNull()
            val message = parsed?.get("message")?.let { runCatching { it.jsonPrimitive.content }.getOrNull() }
                ?: "요청에 실패했습니다. (${res.code})"
            val fields = parsed?.get("errors")?.let { errorsOf(it) } ?: emptyMap()
            val error = ApiException(firstFieldError(fields) ?: message, res.code, fields)
            if (res.code == 401 && session.token != null) onAuthLost?.invoke("다시 로그인해 주세요.")
            if (res.code == 403 && session.token != null && message.contains("계정")) onAuthLost?.invoke(message)
            throw error
        }
    }

    private fun errorsOf(el: JsonElement): Map<String, String> = runCatching {
        (el as JsonObject).mapValues { (_, v) -> v.jsonArray.first().jsonPrimitive.content }
    }.getOrDefault(emptyMap())

    private fun firstFieldError(fields: Map<String, String>) = fields.values.firstOrNull()

    companion object {
        private val JSON = "application/json; charset=utf-8".toMediaType()
    }
}

private suspend fun Call.await(): Response = suspendCancellableCoroutine { cont ->
    enqueue(object : Callback {
        override fun onResponse(call: Call, response: Response) = cont.resume(response)
        override fun onFailure(call: Call, e: IOException) {
            if (!cont.isCancelled) cont.resumeWithException(e)
        }
    })
    cont.invokeOnCancellation { runCatching { cancel() } }
}
