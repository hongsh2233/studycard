import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("org.jetbrains.kotlin.plugin.compose")
    id("org.jetbrains.kotlin.plugin.serialization")
}

// 서버 주소 — 운영 도메인 www.megaversity.net(2026-11-29 확정, docs/02-decisions.md). 개발용(debug)은 로그인 화면에서도 바꿀 수 있다.
// 디버그 앱이 볼 서버 — 기본은 에뮬레이터용 PC 서버, 실기기 시연은 -PDEBUG_API_BASE_URL=https://www.megaversity.net/api/v1/
val debugApiBase = (project.findProperty("DEBUG_API_BASE_URL") as String?) ?: "http://10.0.2.2:8000/api/v1/"
val releaseApiBase = (project.findProperty("API_BASE_URL") as String?) ?: "https://www.megaversity.net/api/v1/"

// 플레이 업로드 키(회의 11-30 §2) — android/keystore.properties(커밋 제외)가 있을 때만 release에 서명한다.
// 키 파일은 저장소 밖에 두고 storeFile에 절대 경로를 적는다. 없으면 서명 없는 release가 만들어진다.
val keystoreProps = Properties().apply {
    val f = rootProject.file("keystore.properties")
    if (f.exists()) f.inputStream().use { load(it) }
}

android {
    namespace = "com.megaversity.wordcard"
    compileSdk = 36

    defaultConfig {
        // 패키지 ID — 스토어에 올리면 바꿀 수 없다(2026-11-12 확정)
        applicationId = "com.megaversity.wordcard"
        minSdk = 26
        targetSdk = 36
        versionCode = 1
        versionName = "0.1.0"
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }

    signingConfigs {
        if (keystoreProps.getProperty("storeFile") != null) {
            create("upload") {
                storeFile = file(keystoreProps.getProperty("storeFile"))
                storePassword = keystoreProps.getProperty("storePassword")
                keyAlias = keystoreProps.getProperty("keyAlias")
                keyPassword = keystoreProps.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        debug {
            // 에뮬레이터에서 PC의 라라벨(포트 8000)
            buildConfigField("String", "API_BASE_URL", "\"$debugApiBase\"")
            applicationIdSuffix = ".debug"
            manifestPlaceholders["cleartext"] = "true"
        }
        release {
            buildConfigField("String", "API_BASE_URL", "\"$releaseApiBase\"")
            signingConfigs.findByName("upload")?.let { signingConfig = it }
            manifestPlaceholders["cleartext"] = "false"
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    kotlinOptions { jvmTarget = "17" }
    buildFeatures {
        compose = true
        buildConfig = true
    }
}

dependencies {
    val composeBom = platform("androidx.compose:compose-bom:2024.10.00")
    implementation(composeBom)
    implementation("androidx.compose.ui:ui")
    implementation("androidx.compose.ui:ui-tooling-preview")
    implementation("androidx.compose.material3:material3")
    implementation("androidx.compose.material:material-icons-core")
    debugImplementation("androidx.compose.ui:ui-tooling")

    implementation("androidx.core:core-ktx:1.13.1")
    implementation("androidx.activity:activity-compose:1.9.3")
    implementation("androidx.lifecycle:lifecycle-runtime-compose:2.8.7")
    implementation("androidx.lifecycle:lifecycle-process:2.8.7")
    implementation("androidx.navigation:navigation-compose:2.8.3")
    implementation("androidx.work:work-runtime-ktx:2.9.1")

    implementation("com.squareup.okhttp3:okhttp:4.12.0")
    implementation("org.jetbrains.kotlinx:kotlinx-serialization-json:1.7.3")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.8.1")
    implementation("io.coil-kt:coil-compose:2.7.0")

    testImplementation("junit:junit:4.13.2")
}
