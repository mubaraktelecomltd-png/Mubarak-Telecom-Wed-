@php
    $isEdit = isset($banner) && $banner && $banner->exists;
    $existingImg = null;
    if ($isEdit) {
        if (!empty($banner->resolved_image_url)) {
            $existingImg = $banner->resolved_image_url;
        } elseif (!empty($banner->image_path)) {
            $clean = ltrim(preg_replace('#^(public/|storage/)#', '', ltrim((string) $banner->image_path, '/')), '/');
            $existingImg = is_file(base_path($clean)) ? url($clean) : asset('storage/' . $clean);
        }
    }
    $titleVal = old('title', $isEdit ? $banner->title : '');
    $subtitleVal = old('subtitle', $isEdit ? $banner->subtitle : '');
    $targetUrlVal = old('target_url', $isEdit ? $banner->target_url : '');
    $sortOrderVal = old('sort_order', $isEdit ? ($banner->sort_order ?? 0) : 0);
    $isActiveVal = (bool) old('is_active', $isEdit ? $banner->is_active : true);
    $startsAtVal = old('starts_at', ($isEdit && $banner->starts_at) ? $banner->starts_at->format('Y-m-d\TH:i') : '');
    $endsAtVal = old('ends_at', ($isEdit && $banner->ends_at) ? $banner->ends_at->format('Y-m-d\TH:i') : '');
@endphp

<div class="dbf-grid">
    <div class="dbf-card">
        <div class="dbf-sec-head">
            <i class="fa-solid fa-sliders"></i>
            <span>Banner Information &amp; Media</span>
        </div>

        <div class="dbf-field">
            <label for="bannerImageInput">Banner Image {{ $isEdit ? '(Optional to replace)' : '' }} @if(!$isEdit)<span class="req">*</span>@endif</label>
            <div class="dbf-drop" id="bannerDropZone">
                <input type="file" id="bannerImageInput" name="image" accept="image/jpg,image/jpeg,image/png,image/webp" class="dbf-hidden" {{ $isEdit ? '' : 'required' }}>
                <div class="dbf-drop-inner">
                    <i class="fa-solid fa-cloud-arrow-up"></i>
                    <strong id="bannerFileName">JPG, JPEG, PNG অথবা WEBP (Max 4MB)</strong>
                    <span>সুন্দর প্রদর্শনের জন্য 16:7 বা 1200×500px রেশিওর ব্যানার দিন</span>
                </div>
            </div>
        </div>

        <div class="dbf-field">
            <label for="bannerTitle">Banner Title (Optional)</label>
            <input type="text" id="bannerTitle" name="title" class="dbf-input" value="{{ $titleVal }}" placeholder="যেমন: ঈদ স্পেশাল ড্রাইভ অফার!">
        </div>

        <div class="dbf-field">
            <label for="bannerSubtitle">Subtitle / Short Description (Optional)</label>
            <textarea id="bannerSubtitle" name="subtitle" rows="2" class="dbf-input dbf-textarea" placeholder="ব্যানারের সংক্ষিপ্ত বিবরণ...">{{ $subtitleVal }}</textarea>
        </div>

        <div class="dbf-field">
            <label for="bannerTargetUrl">Target URL / Redirect Link (Optional)</label>
            <input type="url" id="bannerTargetUrl" name="target_url" class="dbf-input" value="{{ $targetUrlVal }}" placeholder="যেমন: https://demo5.mubkbd.top/drive">
        </div>

        <div class="dbf-row-2">
            <div class="dbf-field">
                <label for="bannerStartsAt">Starts At (Optional)</label>
                <input type="datetime-local" id="bannerStartsAt" name="starts_at" class="dbf-input" value="{{ $startsAtVal }}">
            </div>
            <div class="dbf-field">
                <label for="bannerEndsAt">Ends At (Optional)</label>
                <input type="datetime-local" id="bannerEndsAt" name="ends_at" class="dbf-input" value="{{ $endsAtVal }}">
            </div>
        </div>

        <div class="dbf-row-2">
            <div class="dbf-field">
                <label for="bannerSortOrder">Sort Order</label>
                <input type="number" id="bannerSortOrder" name="sort_order" min="0" class="dbf-input" value="{{ $sortOrderVal }}">
            </div>

            <div class="dbf-field">
                <label>Banner Status</label>
                <div class="dbf-switch-box">
                    <span id="statusLabelText">{{ $isActiveVal ? 'Active' : 'Inactive' }}</span>
                    <label class="dbf-toggle">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" id="bannerActiveChk" name="is_active" value="1" {{ $isActiveVal ? 'checked' : '' }}>
                        <span class="dbf-slider"></span>
                    </label>
                </div>
            </div>
        </div>

        <div class="dbf-actions">
            <button type="submit" class="dbf-btn-save" id="bannerSaveBtn">
                <i class="fa-solid fa-floppy-disk"></i>
                <span>{{ $isEdit ? 'Update Banner' : 'Save Banner' }}</span>
            </button>
            <a href="{{ $listUrl }}" class="dbf-btn-cancel">Cancel</a>
        </div>
    </div>

    <aside class="dbf-sticky">
        <div class="dbf-card">
            <div class="dbf-sec-head">
                <i class="fa-solid fa-eye"></i>
                <span>Live Mobile &amp; Desktop Preview</span>
            </div>

            <div class="dbf-preview-box">
                <img id="bannerLiveImg" src="{{ $existingImg ?? '' }}" alt="Preview" style="{{ $existingImg ? 'display:block;' : 'display:none;' }}">
                <div id="bannerLivePlaceholder" class="dbf-preview-empty" style="{{ $existingImg ? 'display:none;' : 'display:flex;' }}">
                    <i class="fa-regular fa-image"></i>
                    <span>Banner Image Preview</span>
                </div>
                <div class="dbf-preview-caption" id="bannerCaptionBox" style="{{ ($titleVal || $subtitleVal) ? '' : 'display:none;' }}">
                    <strong id="previewBannerTitle">{{ $titleVal }}</strong>
                    <p id="previewBannerSub">{{ $subtitleVal }}</p>
                </div>
            </div>
        </div>
    </aside>
</div>

<style>
.dbf-grid { display: grid; grid-template-columns: 1fr; gap: 18px; }
@media (min-width: 900px) {
    .dbf-grid { grid-template-columns: 1.3fr 0.7fr; align-items: start; }
    .dbf-sticky { position: sticky; top: 18px; }
}
.dbf-card {
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 18px;
    padding: 20px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.05);
}
.dbf-sec-head {
    display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 800;
    color: #0f172a; padding-bottom: 12px; margin-bottom: 16px; border-bottom: 1.5px solid #f1f5f9;
}
.dbf-sec-head i { color: #2563eb; }
.dbf-field { margin-bottom: 14px; }
.dbf-field label { display: block; font-size: 13px; font-weight: 750; color: #1e293b; margin-bottom: 6px; }
.req { color: #e11d48; }
.dbf-input {
    width: 100%; height: 43px; padding: 0 13px; border: 1.5px solid #cbd5e1;
    border-radius: 11px; font-size: 13.5px; color: #0f172a; background: #ffffff; outline: none;
}
.dbf-input:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14); }
.dbf-textarea { height: auto; padding: 10px 13px; resize: vertical; font-family: inherit; }
.dbf-row-2 { display: grid; grid-template-columns: 1fr; gap: 12px; }
@media (min-width: 540px) { .dbf-row-2 { grid-template-columns: 1fr 1fr; } }

.dbf-drop {
    border: 2px dashed #93c5fd; border-radius: 14px; background: #f8fafc;
    padding: 18px 14px; text-align: center; cursor: pointer;
}
.dbf-drop:hover { background: #eff6ff; border-color: #2563eb; }
.dbf-hidden { display: none; }
.dbf-drop-inner { display: flex; flex-direction: column; align-items: center; gap: 4px; }
.dbf-drop-inner i { font-size: 24px; color: #2563eb; }
.dbf-drop-inner strong { font-size: 13px; color: #0f172a; }
.dbf-drop-inner span { font-size: 11.5px; color: #64748b; }

.dbf-switch-box {
    height: 43px; padding: 0 13px; border: 1.5px solid #cbd5e1; border-radius: 11px;
    background: #f8fafc; display: flex; align-items: center; justify-content: space-between;
    font-size: 13.5px; font-weight: 750;
}
.dbf-toggle { position: relative; display: inline-block; width: 46px; height: 25px; }
.dbf-toggle input[type="checkbox"] { opacity: 0; width: 0; height: 0; }
.dbf-slider { position: absolute; cursor: pointer; inset: 0; background: #cbd5e1; border-radius: 999px; transition: .2s; }
.dbf-slider::before {
    position: absolute; content: ""; height: 19px; width: 19px; left: 3px; bottom: 3px;
    background: #ffffff; border-radius: 50%; transition: .2s;
}
.dbf-toggle input[type="checkbox"]:checked + .dbf-slider { background: #10b981; }
.dbf-toggle input[type="checkbox"]:checked + .dbf-slider::before { transform: translateX(21px); }

.dbf-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 6px; }
.dbf-btn-save {
    flex: 1; min-width: 170px; height: 45px; border: 0; border-radius: 12px;
    background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
    color: #ffffff; font-size: 14px; font-weight: 800; cursor: pointer;
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
}
.dbf-btn-cancel {
    height: 45px; padding: 0 18px; border-radius: 12px; border: 1.5px solid #cbd5e1;
    background: #ffffff; color: #334155; font-size: 13.5px; font-weight: 750;
    text-decoration: none; display: inline-flex; align-items: center; justify-content: center;
}

.dbf-preview-box { border-radius: 14px; overflow: hidden; border: 1px solid #cbd5e1; background: #0f172a; }
.dbf-preview-box img { width: 100%; height: 165px; object-fit: cover; }
.dbf-preview-empty {
    height: 165px; flex-direction: column; align-items: center; justify-content: center;
    gap: 6px; color: #94a3b8; font-size: 12.5px; font-weight: 700;
}
.dbf-preview-empty i { font-size: 28px; }
.dbf-preview-caption { padding: 11px 13px; background: #ffffff; }
.dbf-preview-caption strong { display: block; font-size: 13.5px; color: #0f172a; }
.dbf-preview-caption p { margin: 3px 0 0; font-size: 12px; color: #64748b; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const drop = document.getElementById('bannerDropZone');
    const inp = document.getElementById('bannerImageInput');
    const fileLabel = document.getElementById('bannerFileName');
    const liveImg = document.getElementById('bannerLiveImg');
    const livePh = document.getElementById('bannerLivePlaceholder');
    const titleInp = document.getElementById('bannerTitle');
    const subInp = document.getElementById('bannerSubtitle');
    const capBox = document.getElementById('bannerCaptionBox');
    const capTitle = document.getElementById('previewBannerTitle');
    const capSub = document.getElementById('previewBannerSub');
    const activeChk = document.getElementById('bannerActiveChk');
    const statusTxt = document.getElementById('statusLabelText');

    drop?.addEventListener('click', () => inp?.click());
    inp?.addEventListener('change', function () {
        const f = this.files && this.files[0];
        if (!f) return;
        if (fileLabel) fileLabel.textContent = f.name;
        const r = new FileReader();
        r.onload = function (e) {
            if (liveImg) {
                liveImg.src = e.target.result;
                liveImg.style.display = 'block';
            }
            if (livePh) livePh.style.display = 'none';
        };
        r.readAsDataURL(f);
    });

    activeChk?.addEventListener('change', function () {
        if (statusTxt) statusTxt.textContent = this.checked ? 'Active' : 'Inactive';
    });

    function syncCaption() {
        const t = titleInp ? titleInp.value.trim() : '';
        const s = subInp ? subInp.value.trim() : '';
        if (capTitle) capTitle.textContent = t;
        if (capSub) capSub.textContent = s;
        if (capBox) capBox.style.display = (t || s) ? '' : 'none';
    }
    titleInp?.addEventListener('input', syncCaption);
    subInp?.addEventListener('input', syncCaption);
});
</script>
