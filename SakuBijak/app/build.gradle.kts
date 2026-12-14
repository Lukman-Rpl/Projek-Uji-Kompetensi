plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.android)
}

val configuredApiBaseUrl = providers.gradleProperty("SAKU_API_BASE_URL")
    .orElse("https://cavalier-ardently-dreaded.ngrok-free.dev/api/")
    .get()
    .trimEnd('/')
val apiBaseUrl = if (configuredApiBaseUrl.endsWith("/api")) {
    "$configuredApiBaseUrl/"
} else {
    "$configuredApiBaseUrl/api/"
}
val googleWebClientId = providers.gradleProperty("SAKU_GOOGLE_WEB_CLIENT_ID")
    .orElse("930728813096-dbg5uika9akjqgajvui6rq1oatn1iq65.apps.googleusercontent.com")
    .get()

android {
    namespace = "com.example.sakubijak"
    compileSdk = 36

    defaultConfig {
        applicationId = "com.example.sakubijak"
        minSdk = 24
        targetSdk = 36
        versionCode = 1
        versionName = "1.0"

        buildConfigField("String", "API_BASE_URL", "\"$apiBaseUrl\"")
        buildConfigField("String", "GOOGLE_WEB_CLIENT_ID", "\"$googleWebClientId\"")

        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            proguardFiles(
                getDefaultProguardFile("proguard-android-optimize.txt"),
                "proguard-rules.pro"
            )
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_11
        targetCompatibility = JavaVersion.VERSION_11
    }
    kotlinOptions {
        jvmTarget = "11"
    }
    buildFeatures {
        viewBinding = true // Aktifkan View Binding di sini
        buildConfig = true
    }
}

dependencies {
    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.appcompat)
    implementation(libs.material)
    implementation(libs.androidx.activity)
    implementation(libs.androidx.constraintlayout)
    testImplementation(libs.junit)
    androidTestImplementation(libs.androidx.junit)
    androidTestImplementation(libs.androidx.espresso.core)
    implementation("androidx.core:core-splashscreen:1.2.0") // Or the latest version
    implementation("com.squareup.retrofit2:retrofit:2.11.0")
    implementation("com.squareup.retrofit2:converter-gson:2.11.0")
    implementation("com.github.bumptech.glide:glide:4.16.0")
    annotationProcessor("com.github.bumptech.glide:compiler:4.16.0")
    implementation("com.github.bumptech.glide:okhttp3-integration:4.16.0")
    implementation("com.squareup.retrofit2:retrofit:2.9.0")
    implementation("com.squareup.retrofit2:converter-gson:2.9.0")
    implementation("com.squareup.okhttp3:okhttp:4.12.0")
    implementation("com.squareup.okhttp3:logging-interceptor:4.12.0")
    implementation("androidx.credentials:credentials:1.3.0")
    implementation("androidx.credentials:credentials-play-services-auth:1.3.0")
    implementation("com.google.android.libraries.identity.googleid:googleid:1.1.1")
}