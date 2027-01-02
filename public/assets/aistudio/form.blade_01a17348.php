@php
    $isEdit = isset($category) && $category && $category->exists;

    $nameVal        = old('name', $isEdit ? $category->name : '');
    $slugVal        = old('slug', $isEdit ? $category->slug : '');
    $descVal        = old('description', $isEdit ? ($category->description ?? '') : '');
    $iconClassVal   = old('icon_class', $isEdit ? ($category->icon_class ?: 'fas fa-layer-group') : 'fas fa-layer-group');
    $iconColorVal   = old('icon_color', $isEdit ? ($category->icon_color ?: '#2563eb') : '#2563eb');
    $badgeColorVal  = old('badge_color', $isEdit ? ($category->badge_color ?: '#eff6ff') : '#eff6ff');
    $sortOrderVal   = old('sort_order', $isEdit ? ($category->sort_order ?? 0) : 0);
    $isActiveVal    = (bool) old('is_active', $isEdit ? $category->is_active : true);

    $presetIcons = [
        'fas fa-layer-group', 'fas fa-mobile-alt', 'fas fa-bolt', 'fas fa-wifi',
        'fas fa-wallet', 'fas fa-gift', 'fas fa-credit-card', 'fas fa-headset'
    ];
@endphp

<div class="dcf-grid">
    <div class="dcf-main">
        <div class="dcf-card">
            <div class="dcf-head">
                <i class="fa-solid fa-folder-open"></i>
                <span>Category Details &amp; Slug</span>
            </div>

            <div class="dcf-row-2">
                <div class="dcf-field">
                    <label for="catNameInput">Category Name <span class="req">*</span></label>
                    <input type="text" id="catNameInput" name="name" class="dcf-input" value="{{ $nameVal }}" maxlength="100" placeholder="যেমন: Mobile Recharge & Drive" required>
                </div>

                <div class="dcf-field">
                    <label for="catSlugInput">URL Slug (Optional - Auto-generated)</label>
                    <input type="text" id="catSlugInput" name="slug" class="dcf-input" value="{{ $slugVal }}" maxlength="120" placeholder="যেমন: mobile-recharge-drive">
                </div>
            </div>

            <div class="dcf-field">
                <label for="catDescInput">Short Description (Optional)</label>
                <textarea id="catDescInput" name="description" rows="3" class="dcf-textarea" maxlength="500" placeholder="এই ক্যাটাগরির অধীনে কোন ধরনের সার্ভিস আইকন থাকবে তা সংক্ষেপে লিখুন...">{{ $descVal }}</textarea>
            </div>
        </div>

        <div class="dcf-card">
            <div class="dcf-head">
                <i class="fa-solid fa-swatchbook"></i>
                <span>Badge Style, Order &amp; Status</span>
            </div>

            <div class="dcf-field">
                <label for="catIconClassInput">Category Icon Class</label>
                <input type="text" id="catIconClassInput" name="icon_class" class="dcf-input" value="{{ $iconClassVal }}" placeholder="fas fa-layer-group">
                <div class="dcf-presets">
                    @foreach($presetIcons as $pIcon)
                        <button type="button" class="dcf-preset" data-icon="{{ $pIcon }}" title="{{ $pIcon }}">
                            <i class="{{ $pIcon }}"></i>
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="dcf-row-2">
                <div class="dcf-field">
                    <label for="catIconColorPicker">Icon Color</label>
                    <div class="dcf-color-wrap">
                        <input type="color" id="catIconColorPicker" value="{{ $iconColorVal }}">
                        <input type="text" id="catIconColorText" name="icon_color" class="dcf-input" value="{{ $iconColorVal }}">
                    </div>
                </div>

                <div class="dcf-field">
                    <label for="catBadgeColorPicker">Badge Background</label>
                    <div class="dcf-color-wrap">
                        <input type="color" id="catBadgeColorPicker" value="{{ $badgeColorVal }}">
                        <input type="text" id="catBadgeColorText" name="badge_color" class="dcf-input" value="{{ $badgeColorVal }}">
                    </div>
                </div>
            </div>

            <div class="dcf-row-2">
                <div class="dcf-field">
                    <label for="catSortInput">Sort Position</label>
                    <input type="number" id="catSortInput" name="sort_order" min="0" class="dcf-input" value="{{ $sortOrderVal }}">
                </div>

                <div class="dcf-field">
                    <label>Active Status</label>
                    <div class="dcf-switch-card">
                        <span>Category Active</span>
                        <label class="dcf-switch">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ $isActiveVal ? 'checked' : '' }}>
                            <span class="dcf-slider"></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="dcf-actions">
                <button type="submit" class="dcf-save">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>{{ $isEdit ? 'Update Category' : 'Save Category' }}</span>
                </button>
                <a href="{{ $listUrl }}" class="dcf-cancel">Cancel</a>
            </div>
        </div>
    </div>

    <aside class="dcf-sticky">
        <div class="dcf-card">
            <div class="dcf-head">
                <i class="fa-solid fa-eye"></i>
                <span>Live Category Header Preview</span>
            </div>

            <div class="dcf-preview-box">
                <div class="dcf-preview-header">
                    <span id="catPrevBadge" class="dcf-preview-ico" style="background: {{ $badgeColorVal }}; color: {{ $iconColorVal }};">
                        <i id="catPrevFa" class="{{ $iconClassVal }}"></i>
                    </span>
                    <div>
                        <strong id="catPrevName">{{ $nameVal ?: 'Category Name' }}</strong>
                        <small id="catPrevSlug">{{ $slugVal ?: 'category-slug' }}</small>
                    </div>
                </div>
                <p id="catPrevDesc" class="dcf-preview-desc">
                    {{ $descVal ?: 'এই ক্যাটাগরির অধীনে থাকা ড্যাশবোর্ড আইকনগুলো এখানে গ্রুপ হিসেবে প্রদর্শিত হবে।' }}
                </p>
            </div>
        </div>
    </aside>
</div>

<style>
.dcf-grid { display: grid; grid-template-columns: 1fr; gap: 18px; }
@media (min-width: 900px) {
    .dcf-grid { grid-template-columns: 1.35fr 0.65fr; align-items: start; }
    .dcf-sticky { position: sticky; top: 18px; }
}
.dcf-main { display: flex; flex-direction: column; gap: 16px; }
.dcf-card {
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 18px;
    padding: 20px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.05);
}
.dcf-head {
    display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 800;
    color: #0f172a; padding-bottom: 12px; margin-bottom: 15px; border-bottom: 1.5px solid #f1f5f9;
}
.dcf-head i { color: #2563eb; }
.dcf-field { margin-bottom: 13px; }
.dcf-field label { display: block; font-size: 12.5px; font-weight: 750; color: #1e293b; margin-bottom: 6px; }
.req { color: #e11d48; }
.dcf-input {
    width: 100%; height: 42px; padding: 0 13px; border: 1.5px solid #cbd5e1;
    border-radius: 11px; font-size: 13.5px; color: #0f172a; background: #ffffff; outline: none;
}
.dcf-textarea {
    width: 100%; padding: 11px 13px; border: 1.5px solid #cbd5e1;
    border-radius: 11px; font-size: 13.5px; color: #0f172a; background: #ffffff; outline: none; resize: vertical;
}
.dcf-input:focus, .dcf-textarea:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14); }
.dcf-row-2 { display: grid; grid-template-columns: 1fr; gap: 12px; }
@media (min-width: 560px) { .dcf-row-2 { grid-template-columns: 1fr 1fr; } }

.dcf-presets { display: flex; flex-wrap: wrap; gap: 7px; margin-top: 8px; }
.dcf-preset {
    width: 35px; height: 35px; border-radius: 10px; border: 1px solid #cbd5e1;
    background: #f8fafc; color: #1e293b; cursor: pointer; font-size: 14px;
}
.dcf-preset:hover { background: #eff6ff; border-color: #2563eb; color: #2563eb; }

.dcf-color-wrap { display: flex; align-items: center; gap: 8px; }
.dcf-color-wrap input[type="color"] {
    width: 44px; height: 42px; border: 1.5px solid #cbd5e1; border-radius: 10px; padding: 2px; cursor: pointer;
}

.dcf-switch-card {
    height: 42px; padding: 0 12px; border: 1.5px solid #cbd5e1; border-radius: 11px;
    background: #f8fafc; display: flex; align-items: center; justify-content: space-between;
    font-size: 13px; font-weight: 750;
}
.dcf-switch { position: relative; display: inline-block; width: 44px; height: 24px; }
.dcf-switch input[type="checkbox"] { opacity: 0; width: 0; height: 0; }
.dcf-slider { position: absolute; cursor: pointer; inset: 0; background: #cbd5e1; border-radius: 999px; transition: .2s; }
.dcf-slider::before {
    position: absolute; content: ""; height: 18px; width: 18px; left: 3px; bottom: 3px;
    background: #ffffff; border-radius: 50%; transition: .2s;
}
.dcf-switch input[type="checkbox"]:checked + .dcf-slider { background: #10b981; }
.dcf-switch input[type="checkbox"]:checked + .dcf-slider::before { transform: translateX(20px); }

.dcf-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 8px; }
.dcf-save {
    flex: 1; min-width: 170px; height: 45px; border: 0; border-radius: 12px;
    background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
    color: #ffffff; font-size: 14px; font-weight: 800; cursor: pointer;
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
}
.dcf-cancel {
    height: 45px; padding: 0 18px; border-radius: 12px; border: 1.5px solid #cbd5e1;
    background: #ffffff; color: #334155; font-size: 13.5px; font-weight: 750;
    text-decoration: none; display: inline-flex; align-items: center; justify-content: center;
}

.dcf-preview-box {
    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 15px; padding: 16px;
}
.dcf-preview-header { display: flex; align-items: center; gap: 12px; }
.dcf-preview-ico {
    width: 44px; height: 44px; border-radius: 12px; flex-shrink: 0;
    display: inline-flex; align-items: center; justify-content: center; font-size: 18px;
}
.dcf-preview-header strong { display: block; font-size: 14.5px; font-weight: 800; color: #0f172a; }
.dcf-preview-header small { display: block; font-size: 11.5px; color: #64748b; font-family: monospace; }
.dcf-preview-desc { font-size: 12.5px; color: #475569; margin: 12px 0 0; line-height: 1.5; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const nameInp = document.getElementById('catNameInput');
    const slugInp = document.getElementById('catSlugInput');
    const descInp = document.getElementById('catDescInput');
    const iconInp = document.getElementById('catIconClassInput');
    const iconPick = document.getElementById('catIconColorPicker');
    const iconTxt = document.getElementById('catIconColorText');
    const badgePick = document.getElementById('catBadgeColorPicker');
    const badgeTxt = document.getElementById('catBadgeColorText');

    const prevName = document.getElementById('catPrevName');
    const prevSlug = document.getElementById('catPrevSlug');
    const prevDesc = document.getElementById('catPrevDesc');
    const prevBadge = document.getElementById('catPrevBadge');
    const prevFa = document.getElementById('catPrevFa');

    nameInp?.addEventListener('input', () => {
        if (prevName) prevName.textContent = nameInp.value.trim() || 'Category Name';
    });
    slugInp?.addEventListener('input', () => {
        if (prevSlug) prevSlug.textContent = slugInp.value.trim() || 'category-slug';
    });
    descInp?.addEventListener('input', () => {
        if (prevDesc) prevDesc.textContent = descInp.value.trim() || 'এই ক্যাটাগরির অধীনে থাকা ড্যাশবোর্ড আইকনগুলো এখানে গ্রুপ হিসেবে প্রদর্শিত হবে।';
    });
    iconInp?.addEventListener('input', () => {
        if (prevFa) prevFa.className = iconInp.value.trim() || 'fas fa-layer-group';
    });

    document.querySelectorAll('.dcf-preset').forEach(btn => {
        btn.addEventListener('click', () => {
            const ic = btn.getAttribute('data-icon');
            if (iconInp) iconInp.value = ic;
            if (prevFa) prevFa.className = ic;
        });
    });

    iconPick?.addEventListener('input', () => {
        iconTxt.value = iconPick.value;
        prevBadge.style.color = iconPick.value;
    });
    iconTxt?.addEventListener('input', () => {
        iconPick.value = iconTxt.value;
        prevBadge.style.color = iconTxt.value;
    });
    badgePick?.addEventListener('input', () => {
        badgeTxt.value = badgePick.value;
        prevBadge.style.background = badgePick.value;
    });
    badgeTxt?.addEventListener('input', () => {
        badgePick.value = badgeTxt.value;
        prevBadge.style.background = badgeTxt.value;
    });
});
</script>
