package com.example.ui.screens

import android.content.Context
import android.provider.ContactsContract
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBars
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Contacts
import androidx.compose.material.icons.filled.Person
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import coil.compose.AsyncImage
import com.example.R
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlin.math.abs

data class PhoneContactItem(
    val id: String,
    val name: String,
    val rawNumber: String,
    val dialNumber: String,
    val photoUri: String?,
)

private val ContactAvatarPalette = listOf(
    Color(0xFF9D174D),
    Color(0xFF9F1239),
    Color(0xFF4D7C0F),
    Color(0xFF1D4ED8),
    Color(0xFF78350F),
    Color(0xFF166534),
    Color(0xFF0F766E),
    Color(0xFF6D28D9),
)

internal fun normalizePickedPhoneNumber(raw: String): String {
    val trimmed = raw.trim()
    val hasStarOrHash = trimmed.contains('*') || trimmed.contains('#')
    if (hasStarOrHash) {
        return trimmed.replace(Regex("\\s+"), "")
    }

    val digits = trimmed.replace(Regex("\\D+"), "")
    if (digits.startsWith("88001") && digits.length == 14) {
        return digits.substring(3)
    }
    if (digits.startsWith("880") && digits.length == 13) {
        return "0" + digits.substring(3)
    }
    if (digits.startsWith("88") && digits.length == 13) {
        return digits.substring(2)
    }
    if (digits.isNotEmpty()) {
        return digits
    }
    return trimmed
}

private fun isPhoneLikeName(name: String): Boolean {
    val cleaned = name.trim()
    if (cleaned.isEmpty()) return true
    return cleaned.all { it.isDigit() || it == '+' || it == '-' || it == ' ' || it == '(' || it == ')' }
}

private fun avatarColorFor(key: String): Color {
    val idx = abs(key.hashCode()) % ContactAvatarPalette.size
    return ContactAvatarPalette[idx]
}

suspend fun loadDeviceContacts(context: Context): List<PhoneContactItem> = withContext(Dispatchers.IO) {
    val result = mutableListOf<PhoneContactItem>()
    val seen = HashSet<String>()

    val projection = arrayOf(
        ContactsContract.CommonDataKinds.Phone.CONTACT_ID,
        ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME_PRIMARY,
        ContactsContract.CommonDataKinds.Phone.NUMBER,
        ContactsContract.CommonDataKinds.Phone.PHOTO_THUMBNAIL_URI,
    )

    runCatching {
        context.contentResolver.query(
            ContactsContract.CommonDataKinds.Phone.CONTENT_URI,
            projection,
            null,
            null,
            "${ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME_PRIMARY} COLLATE NOCASE ASC",
        )?.use { cursor ->
            val idIdx = cursor.getColumnIndex(ContactsContract.CommonDataKinds.Phone.CONTACT_ID)
            val nameIdx = cursor.getColumnIndex(ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME_PRIMARY)
            val numIdx = cursor.getColumnIndex(ContactsContract.CommonDataKinds.Phone.NUMBER)
            val photoIdx = cursor.getColumnIndex(ContactsContract.CommonDataKinds.Phone.PHOTO_THUMBNAIL_URI)

            while (cursor.moveToNext()) {
                val rawNum = if (numIdx >= 0) cursor.getString(numIdx).orEmpty().trim() else ""
                if (rawNum.isBlank()) continue

                val rawName = if (nameIdx >= 0) cursor.getString(nameIdx).orEmpty().trim() else ""
                val displayName = if (rawName.isNotBlank()) rawName else rawNum
                val contactId = if (idIdx >= 0) cursor.getString(idIdx).orEmpty() else ""
                val photoUri = if (photoIdx >= 0) cursor.getString(photoIdx)?.takeIf { it.isNotBlank() } else null
                val dialNum = normalizePickedPhoneNumber(rawNum)

                val dedupeKey = "${displayName.lowercase()}|$dialNum"
                if (!seen.add(dedupeKey)) continue

                result.add(
                    PhoneContactItem(
                        id = "${contactId}_${result.size}",
                        name = displayName,
                        rawNumber = rawNum,
                        dialNumber = dialNum,
                        photoUri = photoUri,
                    ),
                )
            }
        }
    }

    result
}

@Composable
fun ContactPickerDialog(
    onDismiss: () -> Unit,
    onContactSelected: (PhoneContactItem) -> Unit,
) {
    val context = LocalContext.current
    var searchQuery by remember { mutableStateOf("") }
    var contacts by remember { mutableStateOf<List<PhoneContactItem>>(emptyList()) }
    var isLoading by remember { mutableStateOf(true) }

    LaunchedEffect(Unit) {
        isLoading = true
        contacts = loadDeviceContacts(context)
        isLoading = false
    }

    val filteredContacts by remember(contacts, searchQuery) {
        derivedStateOf {
            val q = searchQuery.trim().lowercase()
            if (q.isEmpty()) {
                contacts
            } else {
                val qDigits = q.replace(Regex("\\D+"), "")
                contacts.filter { item ->
                    item.name.lowercase().contains(q) ||
                        item.rawNumber.lowercase().contains(q) ||
                        item.dialNumber.lowercase().contains(q) ||
                        (qDigits.isNotEmpty() && item.dialNumber.contains(qDigits))
                }
            }
        }
    }

    Dialog(
        onDismissRequest = onDismiss,
        properties = DialogProperties(
            usePlatformDefaultWidth = false,
            decorFitsSystemWindows = false,
        ),
    ) {
        Surface(
            modifier = Modifier
                .fillMaxSize()
                .testTag("contact_picker_dialog"),
            color = Color.White,
        ) {
            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .navigationBarsPadding(),
            ) {
                // Header bar matching the Topup contact list reference
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .background(Color(0xFF5A5B63))
                        .windowInsetsPadding(WindowInsets.statusBars)
                        .height(54.dp)
                        .padding(horizontal = 6.dp),
                ) {
                    Text(
                        text = stringResource(R.string.contact_picker_title),
                        color = Color(0xFF0A1736),
                        fontSize = 20.sp,
                        fontWeight = FontWeight.Bold,
                        modifier = Modifier.align(Alignment.Center),
                    )

                    IconButton(
                        onClick = onDismiss,
                        modifier = Modifier
                            .align(Alignment.CenterEnd)
                            .testTag("contact_picker_close_button"),
                    ) {
                        Box(
                            contentAlignment = Alignment.Center,
                            modifier = Modifier
                                .size(30.dp)
                                .background(Color(0xFFF97316), CircleShape),
                        ) {
                            Icon(
                                imageVector = Icons.Filled.Close,
                                contentDescription = stringResource(R.string.contact_picker_close_cd),
                                tint = Color(0xFF1E3A8A),
                                modifier = Modifier.size(18.dp),
                            )
                        }
                    }
                }

                // Search bar
                Surface(
                    shape = RoundedCornerShape(10.dp),
                    color = Color.White,
                    border = BorderStroke(1.dp, Color(0xFFCBD5E1)),
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 12.dp, vertical = 10.dp)
                        .heightIn(min = 48.dp),
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 14.dp, vertical = 10.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Box(modifier = Modifier.weight(1f)) {
                            if (searchQuery.isEmpty()) {
                                Text(
                                    text = stringResource(R.string.contact_picker_search_hint),
                                    color = Color(0xFF64748B),
                                    fontSize = 15.5.sp,
                                )
                            }
                            BasicTextField(
                                value = searchQuery,
                                onValueChange = { searchQuery = it },
                                singleLine = true,
                                textStyle = TextStyle(
                                    color = Color(0xFF0F172A),
                                    fontSize = 15.5.sp,
                                    fontWeight = FontWeight.Medium,
                                ),
                                cursorBrush = SolidColor(Color(0xFF0F766E)),
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .testTag("contact_picker_search_input"),
                            )
                        }
                        if (searchQuery.isNotEmpty()) {
                            IconButton(
                                onClick = { searchQuery = "" },
                                modifier = Modifier
                                    .size(48.dp)
                                    .testTag("contact_picker_clear_search"),
                            ) {
                                Icon(
                                    imageVector = Icons.Filled.Close,
                                    contentDescription = stringResource(R.string.contact_picker_clear_cd),
                                    tint = Color(0xFF64748B),
                                    modifier = Modifier.size(18.dp),
                                )
                            }
                        }
                    }
                }

                when {
                    isLoading -> {
                        Box(
                            modifier = Modifier
                                .fillMaxWidth()
                                .weight(1f),
                            contentAlignment = Alignment.Center,
                        ) {
                            Column(horizontalAlignment = Alignment.CenterHorizontally) {
                                CircularProgressIndicator(
                                    color = Color(0xFF059669),
                                    strokeWidth = 3.dp,
                                    modifier = Modifier.size(34.dp),
                                )
                                Spacer(modifier = Modifier.height(12.dp))
                                Text(
                                    text = stringResource(R.string.contact_picker_loading),
                                    color = Color(0xFF475569),
                                    fontSize = 14.sp,
                                )
                            }
                        }
                    }

                    filteredContacts.isEmpty() -> {
                        Box(
                            modifier = Modifier
                                .fillMaxWidth()
                                .weight(1f)
                                .padding(horizontal = 24.dp),
                            contentAlignment = Alignment.Center,
                        ) {
                            Column(
                                horizontalAlignment = Alignment.CenterHorizontally,
                                verticalArrangement = Arrangement.Center,
                            ) {
                                Box(
                                    contentAlignment = Alignment.Center,
                                    modifier = Modifier
                                        .size(64.dp)
                                        .background(Color(0xFFECFDF5), CircleShape),
                                ) {
                                    Icon(
                                        imageVector = Icons.Filled.Contacts,
                                        contentDescription = null,
                                        tint = Color(0xFF059669),
                                        modifier = Modifier.size(30.dp),
                                    )
                                }
                                Spacer(modifier = Modifier.height(12.dp))
                                Text(
                                    text = stringResource(
                                        if (searchQuery.isNotBlank()) {
                                            R.string.contact_picker_empty_search
                                        } else {
                                            R.string.contact_picker_empty
                                        },
                                    ),
                                    color = Color(0xFF334155),
                                    fontSize = 15.sp,
                                    fontWeight = FontWeight.SemiBold,
                                )
                            }
                        }
                    }

                    else -> {
                        LazyColumn(
                            modifier = Modifier
                                .fillMaxWidth()
                                .weight(1f)
                                .testTag("contact_picker_list"),
                            contentPadding = PaddingValues(bottom = 16.dp),
                        ) {
                            items(
                                items = filteredContacts,
                                key = { it.id },
                            ) { contact ->
                                ContactPickerRow(
                                    contact = contact,
                                    onClick = { onContactSelected(contact) },
                                )
                                HorizontalDivider(
                                    color = Color(0xFFF1F5F9),
                                    thickness = 0.6.dp,
                                    modifier = Modifier.padding(start = 74.dp),
                                )
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun ContactPickerRow(
    contact: PhoneContactItem,
    onClick: () -> Unit,
) {
    val showPersonSilhouette = isPhoneLikeName(contact.name)
    val circleColor = if (showPersonSilhouette) {
        Color(0xFF15803D)
    } else {
        avatarColorFor(contact.name)
    }
    val initialChar = contact.name.trim().firstOrNull()?.uppercaseChar()?.toString() ?: "#"

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .heightIn(min = 64.dp)
            .clickable(onClick = onClick)
            .padding(horizontal = 14.dp, vertical = 10.dp)
            .testTag("contact_picker_item"),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .size(46.dp)
                .clip(CircleShape)
                .background(circleColor),
        ) {
            if (!contact.photoUri.isNullOrBlank()) {
                AsyncImage(
                    model = contact.photoUri,
                    contentDescription = contact.name,
                    contentScale = ContentScale.Crop,
                    modifier = Modifier
                        .fillMaxSize()
                        .clip(CircleShape),
                )
            } else if (showPersonSilhouette) {
                Icon(
                    imageVector = Icons.Filled.Person,
                    contentDescription = null,
                    tint = Color.White,
                    modifier = Modifier.size(28.dp),
                )
            } else {
                Text(
                    text = initialChar,
                    color = Color.White,
                    fontSize = 20.sp,
                    fontWeight = FontWeight.Bold,
                )
            }
        }

        Spacer(modifier = Modifier.width(14.dp))

        Column(modifier = Modifier.weight(1f)) {
            Text(
                text = contact.name,
                color = Color(0xFF0F172A),
                fontSize = 16.sp,
                fontWeight = FontWeight.Bold,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
            )
            Spacer(modifier = Modifier.height(2.dp))
            Text(
                text = contact.rawNumber,
                color = Color(0xFF334155),
                fontSize = 14.sp,
                fontWeight = FontWeight.Normal,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
            )
        }
    }
}

@Composable
fun ContactPermissionRationaleDialog(
    permanentlyDenied: Boolean,
    onRetryPermission: () -> Unit,
    onOpenSettings: () -> Unit,
    onDismiss: () -> Unit,
) {
    AlertDialog(
        onDismissRequest = onDismiss,
        shape = RoundedCornerShape(22.dp),
        containerColor = Color.White,
        icon = {
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(52.dp)
                    .background(Color(0xFFECFDF5), CircleShape),
            ) {
                Icon(
                    imageVector = Icons.Filled.Contacts,
                    contentDescription = null,
                    tint = Color(0xFF059669),
                    modifier = Modifier.size(26.dp),
                )
            }
        },
        title = {
            Text(
                text = stringResource(R.string.contact_perm_dialog_title),
                fontWeight = FontWeight.Bold,
                color = Color(0xFF0F172A),
            )
        },
        text = {
            Text(
                text = stringResource(R.string.contact_perm_dialog_body),
                color = Color(0xFF475569),
                fontSize = 14.sp,
            )
        },
        confirmButton = {
            Button(
                onClick = if (permanentlyDenied) onOpenSettings else onRetryPermission,
                shape = RoundedCornerShape(12.dp),
                colors = ButtonDefaults.buttonColors(
                    containerColor = Color(0xFF059669),
                    contentColor = Color.White,
                ),
                modifier = Modifier.testTag("contact_perm_confirm_button"),
            ) {
                Text(
                    text = stringResource(
                        if (permanentlyDenied) {
                            R.string.contact_perm_settings
                        } else {
                            R.string.contact_perm_allow
                        },
                    ),
                    fontWeight = FontWeight.SemiBold,
                )
            }
        },
        dismissButton = {
            TextButton(
                onClick = onDismiss,
                modifier = Modifier.testTag("contact_perm_cancel_button"),
            ) {
                Text(
                    text = stringResource(R.string.contact_perm_cancel),
                    color = Color(0xFF475569),
                    fontWeight = FontWeight.SemiBold,
                )
            }
        },
    )
}
