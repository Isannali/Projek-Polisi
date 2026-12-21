import org.jetbrains.kotlin.gradle.dsl.JvmTarget

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("org.jetbrains.kotlin.plugin.compose")
}

// Build release wajib menyebut alamat server: ./gradlew assembleRelease -PapiRelease=https://host/api/
gradle.taskGraph.whenReady {
    if (allTasks.any { it.name.contains("Release") && it.project == project } && project.findProperty("apiRelease") == null) {
        throw GradleException("Set -PapiRelease=https://<host>/api/ untuk build release.")
    }
}

android {
    namespace = "id.senlert.app"
    compileSdk = 36

    defaultConfig {
        applicationId = "com.github.juanryz.polisi"
        minSdk = 26
        targetSdk = 36
        versionCode = 1
        versionName = "0.1.0"
        // Emulator Android memakai 10.0.2.2 untuk mencapai localhost mesin host.
        buildConfigField("String", "API_BASE", "\"${project.findProperty("apiDebug") ?: "http://10.0.2.2:8000/api/"}\"")
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            buildConfigField("String", "API_BASE", "\"${project.findProperty("apiRelease") ?: ""}\"")
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    buildFeatures {
        compose = true
        buildConfig = true
    }
}

kotlin {
    compilerOptions {
        jvmTarget.set(JvmTarget.JVM_17)
    }
}

dependencies {
    implementation("androidx.core:core-ktx:1.16.0")
    implementation("androidx.activity:activity-compose:1.10.1")
    implementation("androidx.lifecycle:lifecycle-runtime-ktx:2.9.2")
    implementation("androidx.lifecycle:lifecycle-viewmodel-compose:2.9.2")
    implementation("androidx.security:security-crypto:1.1.0-alpha06")
    implementation("com.squareup.okhttp3:okhttp:4.12.0")
    implementation("org.osmdroid:osmdroid-android:6.1.20")

    implementation(platform("androidx.compose:compose-bom:2025.08.00"))
    implementation("androidx.compose.ui:ui")
    implementation("androidx.compose.material3:material3")
    implementation("androidx.compose.material:material-icons-core")
    debugImplementation("androidx.compose.ui:ui-tooling")

    testImplementation("junit:junit:4.13.2")
}
