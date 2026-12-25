package com.trunk.trunk_app

import android.content.ContentValues
import android.content.Intent
import android.media.MediaScannerConnection
import android.net.Uri
import android.os.Build
import android.os.Environment
import android.provider.MediaStore
import android.provider.Settings
import androidx.core.content.FileProvider
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.io.File
import java.io.FileInputStream
import java.io.FileOutputStream
import java.security.MessageDigest

class MainActivity: FlutterActivity() {
    private val mediaChannelName = "com.trunk.trunk_app/media"
    private val updaterChannelName = "com.trunk.trunk_app/app_updater"

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, mediaChannelName).setMethodCallHandler { call, result ->
            if (call.method == "saveImageToGallery") {
                val bytes = call.argument<ByteArray>("bytes")
                val fileName = call.argument<String>("fileName") ?: "trunk-qr-${System.currentTimeMillis()}.png"
                val mimeType = call.argument<String>("mimeType") ?: "image/png"
                if (bytes == null || bytes.isEmpty()) {
                    result.error("INVALID_ARGS", "Image bytes are missing.", null)
                    return@setMethodCallHandler
                }
                try {
                    val savedLabel = saveImageBytes(bytes, fileName, mimeType)
                    result.success(savedLabel)
                } catch (e: Exception) {
                    result.error("SAVE_FAILED", e.message ?: "Could not save QR image.", null)
                }
            } else {
                result.notImplemented()
            }
        }

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, updaterChannelName).setMethodCallHandler { call, result ->
            when (call.method) {
                "getAppVersion" -> {
                    try {
                        val pInfo = packageManager.getPackageInfo(packageName, 0)
                        val versionCode = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                            pInfo.longVersionCode
                        } else {
                            @Suppress("DEPRECATION")
                            pInfo.versionCode.toLong()
                        }
                        result.success(
                            mapOf(
                                "versionCode" to versionCode,
                                "versionName" to (pInfo.versionName ?: "1.0.0"),
                            )
                        )
                    } catch (e: Exception) {
                        result.error("VERSION_ERROR", e.message, null)
                    }
                }
                "getApkDownloadPath" -> {
                    val fileName = call.argument<String>("fileName") ?: "trunk-update.apk"
                    val dir = File(applicationContext.cacheDir, "apk_updates")
                    if (!dir.exists()) dir.mkdirs()
                    result.success(File(dir, fileName).absolutePath)
                }
                "verifyAndInstallApk" -> {
                    val filePath = call.argument<String>("filePath")
                    val expectedSha256 = call.argument<String>("expectedSha256")?.trim()?.lowercase() ?: ""
                    if (filePath.isNullOrBlank()) {
                        result.error("INVALID_ARGS", "APK file path is required.", null)
                        return@setMethodCallHandler
                    }
                    try {
                        val status = verifyAndLaunchApkInstaller(filePath, expectedSha256)
                        result.success(status)
                    } catch (e: SecurityException) {
                        result.error("SECURITY_ERROR", e.message, null)
                    } catch (e: Exception) {
                        result.error("INSTALL_ERROR", e.message ?: "Could not start package installer.", null)
                    }
                }
                else -> result.notImplemented()
            }
        }
    }

    private fun verifyAndLaunchApkInstaller(filePath: String, expectedSha256: String): String {
        val apkFile = File(filePath)
        if (!apkFile.exists() || apkFile.length() == 0L) {
            throw IllegalStateException("Downloaded APK file was not found.")
        }

        if (expectedSha256.isNotEmpty()) {
            val actualHash = sha256OfFile(apkFile)
            if (actualHash != expectedSha256) {
                apkFile.delete()
                throw SecurityException("APK SHA-256 verification failed. File removed for your safety.")
            }
        }

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && !packageManager.canRequestPackageInstalls()) {
            val permIntent = Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES).apply {
                data = Uri.parse("package:$packageName")
                addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            }
            startActivity(permIntent)
            return "NEEDS_PERMISSION"
        }

        val apkUri = FileProvider.getUriForFile(
            applicationContext,
            "${applicationContext.packageName}.fileprovider",
            apkFile
        )
        val installIntent = Intent(Intent.ACTION_VIEW).apply {
            setDataAndType(apkUri, "application/vnd.android.package-archive")
            addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_GRANT_READ_URI_PERMISSION)
        }
        startActivity(installIntent)
        return "INSTALLER_LAUNCHED"
    }

    private fun sha256OfFile(file: File): String {
        val digest = MessageDigest.getInstance("SHA-256")
        val buffer = ByteArray(8192)
        FileInputStream(file).use { input ->
            var read = input.read(buffer)
            while (read != -1) {
                digest.update(buffer, 0, read)
                read = input.read(buffer)
            }
        }
        return digest.digest().joinToString("") { "%02x".format(it) }
    }

    private fun saveImageBytes(bytes: ByteArray, fileName: String, mimeType: String): String {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            val values = ContentValues().apply {
                put(MediaStore.Images.Media.DISPLAY_NAME, fileName)
                put(MediaStore.Images.Media.MIME_TYPE, mimeType)
                put(MediaStore.Images.Media.RELATIVE_PATH, "${Environment.DIRECTORY_PICTURES}/TRUNK")
                put(MediaStore.Images.Media.IS_PENDING, 1)
            }
            val resolver = applicationContext.contentResolver
            val uri = resolver.insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, values)
                ?: throw IllegalStateException("Could not create gallery entry.")
            resolver.openOutputStream(uri)?.use { stream ->
                stream.write(bytes)
                stream.flush()
            } ?: throw IllegalStateException("Could not open gallery stream.")
            values.clear()
            values.put(MediaStore.Images.Media.IS_PENDING, 0)
            resolver.update(uri, values, null, null)
            return "Pictures/TRUNK/$fileName"
        }

        val dir = File(
            Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_PICTURES),
            "TRUNK"
        )
        if (!dir.exists()) {
            dir.mkdirs()
        }
        val target = if (dir.canWrite()) {
            File(dir, fileName)
        } else {
            File(applicationContext.getExternalFilesDir(Environment.DIRECTORY_PICTURES), fileName)
        }
        FileOutputStream(target).use { out ->
            out.write(bytes)
            out.flush()
        }
        MediaScannerConnection.scanFile(applicationContext, arrayOf(target.absolutePath), arrayOf(mimeType), null)
        return target.absolutePath
    }
}
