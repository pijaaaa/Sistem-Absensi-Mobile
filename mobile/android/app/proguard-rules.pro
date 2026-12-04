# Add project specific ProGuard rules here.

# Flutter plugins (camera, google_mlkit_face_detection, ...)
-keep class io.flutter.plugins.** { *; }
-keep class com.arthenica.** { *; }

# Keep FaceService model classes
-keep class mobile.features.face.** { *; }
-keep class mobile.core.models.** { *; }

# Dio / OkHttp
-dontwarn okhttp3.**
-dontwarn okio.**
-dontwarn javax.annotation.**
-dontwarn kotlin.**
# WorkManager memakai Room; R8 membuang/mengganti nama WorkDatabase_Impl yang
# dicari lewat refleksi, sehingga app crash saat start di build release.
-keep class * extends androidx.room.RoomDatabase { <init>(); }
-keep class androidx.work.impl.WorkDatabase_Impl { *; }
-keep class androidx.work.** { *; }

# Plugin google_mlkit_* membaca kelas lewat refleksi/JNI; tanpa keep, R8 merusaknya
# dan analyzeFace gagal (NullPointerException) di build release.
-keep class com.google_mlkit_commons.** { *; }
-keep class com.google_mlkit_face_detection.** { *; }
-keep class com.google.mlkit.** { *; }
-keep class com.google.android.gms.internal.mlkit_vision_** { *; }
-dontwarn com.google.mlkit.**

# Firebase menemukan komponen (Crashlytics, Messaging, ...) lewat refleksi constructor
# tanpa argumen; R8 full mode (AGP 9) membuangnya → "component is not present".
-keep class * implements com.google.firebase.components.ComponentRegistrar { <init>(); }

# flutter_local_notifications menyimpan jadwal notifikasi dengan Gson (TypeToken
# generik); tanpa ini R8 membuang tipe → jadwal gagal dibaca di build release.
-keep class com.dexterous.** { *; }
-keepattributes Signature
-keep class com.google.gson.reflect.TypeToken { *; }
-keep class * extends com.google.gson.reflect.TypeToken
