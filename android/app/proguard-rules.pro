# kotlinx.serialization — @Serializable 클래스의 직렬화기 유지
-keepattributes *Annotation*, InnerClasses
-dontnote kotlinx.serialization.**
-keepclassmembers class kotlinx.serialization.json.** { *** Companion; }
-keepclasseswithmembers class kotlinx.serialization.json.** { kotlinx.serialization.KSerializer serializer(...); }
-keep,includedescriptorclasses class com.megaversity.wordcard.**$$serializer { *; }
-keepclassmembers class com.megaversity.wordcard.** { *** Companion; }
-keepclasseswithmembers class com.megaversity.wordcard.** { kotlinx.serialization.KSerializer serializer(...); }
-dontwarn okhttp3.internal.platform.**
-dontwarn org.conscrypt.**
