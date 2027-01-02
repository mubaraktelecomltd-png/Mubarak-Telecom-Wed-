@php
    $isEdit = isset($icon) && $icon && $icon->exists;
    $categoriesList = $categories ?? collect();

    $existingImg = null;
    if ($isEdit && !empty($icon->image_path)) {
        if (!empty($icon->resolved_image_url)) {
            $existingImg = $icon->resolved_image_url;
        } else {
            $clean = ltrim(preg_replace('#^(public/|storage/)#', '', ltrim((string) $icon->image_path, '/')), '/');
            $existingImg = is_file(base_path($clean)) ? url($clean) : asset('storage/' . $clean);
        }
    }

    $titleVal      = old('title', $isEdit ? $icon->title : '');
    $slugVal       = old('slug', $isEdit ? $icon->slug : '');
    $categoryVal   = old('category_id', $isEdit ? $icon->category_id : '');
    $iconTypeVal   = old('icon_type', $isEdit ? ($icon->icon_type ?: 'fontawesome') : 'fontawesome');
    $iconClassVal  = old('icon_class', $isEdit ? ($icon->icon_class ?: 'fas fa-mobile-alt') : 'fas fa-mobile-alt');
    $iconColorVal  = old('icon_color', $isEdit ? ($icon->icon_color ?: '#2563eb') : '#2563eb');
    $bgColorVal    = old('background_color', $isEdit ? ($icon->background_color ?: '#eff6ff') : '#eff6ff');
    $routeNameVal  = old('route_name', $isEdit ? ($icon->route_name ?? '') : '');
    $targetUrlVal  = old('url', old('target_url', $isEdit ? ($icon->url ?? $icon->target_url ?? '') : ''));
    $targetTypeVal = old('target_type', $isEdit ? ($icon->target_type ?? 'internal') : 'internal');
    $badgeTextVal  = old('badge_text', $isEdit ? ($icon->badge_text ?? '') : '');
    $sortOrderVal  = old('sort_order', $isEdit ? ($icon->sort_order ?? 0) : 0);
    $showDashVal   = (bool) old('show_on_dashboard', $isEdit ? $icon->show_on_dashboard : true);
    $isActiveVal   = (bool) old('is_active', $isEdit ? $icon->is_active : true);
    $openNewTabVal = (bool) old('open_in_new_tab', $isEdit ? ($icon->open_in_new_tab ?? false) : false);

    $quickIcons = [
        'fas fa-mobile-alt', 'fas fa-bolt', 'fas fa-wifi', 'fas fa-sim-card',
        'fas fa-wallet', 'fas fa-paper-plane', 'fas fa-history', 'fas fa-headset',
        'fas fa-gift', 'fas fa-store', 'fas fa-file-invoice-dollar', 'fas fa-shield-alt',
        'fas fa-hand-holding-usd', 'fas fa-coins', 'fas fa-money-bill-wave'
    ];
@endphp

<div class="dif-grid">
    <div class="dif-main">
        <div class="dif-card">
            <div class="dif-sec-head">
                <i class="fa-solid fa-circle-info"></i>
                <span>Basic Information &amp; Category</span>
            </div>

            <div class="dif-row-2">
                <div class="dif-field">
                    <label for="iconTitleInput">Icon Title <span class="req">*</span></label>
                    <input type="text" id="iconTitleInput" name="title" class="dif-input" value="{{ $titleVal }}" placeholder="যেমন: ফ্লেক্সিলোড / ড্রাইভ প্যাক" required>
                </div>
                <div class="dif-field">
                    <label for="iconSlugInput">Unique Slug (Auto-generated if empty)</label>
                    <input type="text" id="iconSlugInput" name="slug" class="dif-input" value="{{ $slugVal }}" placeholder="যেমন: flexiload-recharge">
                </div>
            </div>

            <div class="dif-row-2">
                <div class="dif-field">
                    <label for="iconCategorySelect">Category</label>
                    <select id="iconCategorySelect" name="category_id" class="dif-input">
                        <option value="">-- Uncategorized --</option>
                        @foreach($categoriesList as $cat)
                            <option value="{{ $cat->id }}" {{ (string) $categoryVal === (string) $cat->id ? 'selected' : '' }}>
                                {{ $cat->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="dif-field">
                    <label for="iconBadgeInput">Badge Tag (Optional)</label>
                    <input type="text" id="iconBadgeInput" name="badge_text" class="dif-input" value="{{ $badgeTextVal }}" placeholder="যেমন: HOT, NEW, 5% OFF">
                </div>
            </div>
        </div>

        <div class="dif-card">
            <div class="dif-sec-head">
                <i class="fa-solid fa-palette"></i>
                <span>Icon Artwork &amp; Color Theme</span>
            </div>

            <div class="dif-field">
                <label>Icon Source Type</label>
                <div class="dif-type-tabs">
                    <label class="dif-radio-card">
                        <input type="radio" name="icon_type" value="fontawesome" {{ $iconTypeVal === 'fontawesome' ? 'checked' : '' }}>
                        <span><i class="fa-solid fa-icons"></i> Font Awesome Class</span>
                    </label>
                    <label class="dif-radio-card">
                        <input type="radio" name="icon_type" value="image" {{ $iconTypeVal === 'image' ? 'checked' : '' }}>
                        <span><i class="fa-regular fa-image"></i> Custom Image Upload</span>
                    </label>
                </div>
            </div>

            <div id="faInputPanel" style="{{ $iconTypeVal === 'fontawesome' ? '' : 'display:none;' }}">
                <div class="dif-field">
                    <label for="iconClassInput">Font Awesome Class</label>
                    <input type="text" id="iconClassInput" name="icon_class" class="dif-input" value="{{ $iconClassVal }}" placeholder="fas fa-mobile-alt">
                    <div class="dif-preset-icons">
                        @foreach($quickIcons as $qClass)
                            <button type="button" class="dif-preset-btn" data-icon="{{ $qClass }}" title="{{ $qClass }}">
                                <i class="{{ $qClass }}"></i>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <div id="imgInputPanel" style="{{ $iconTypeVal === 'image' ? '' : 'display:none;' }}">
                <div class="dif-field">
                    <label for="iconImageFile">Upload Icon Image (PNG, SVG, WEBP, JPG - Max 2MB)</label>
                    <div class="dif-drop" id="iconDropZone">
                        <input type="file" id="iconImageFile" name="image" accept="image/png,image/jpeg,image/jpg,image/webp,image/svg+xml" class="dif-hidden">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <strong id="iconFileName">ক্লিক করে আইকন ছবি নির্বাচন করুন (128×128px বর্গাকার ভালো)</strong>
                    </div>
                </div>
            </div>

            <div class="dif-row-2">
                <div class="dif-field">
                    <label for="iconColorPicker">Icon Color</label>
                    <div class="dif-color-row">
                        <input type="color" id="iconColorPicker" value="{{ $iconColorVal }}">
                        <input type="text" id="iconColorText" name="icon_color" class="dif-input" value="{{ $iconColorVal }}">
                    </div>
                </div>
                <div class="dif-field">
                    <label for="bgColorPicker">Background Color</label>
                    <div class="dif-color-row">
                        <input type="color" id="bgColorPicker" value="{{ $bgColorVal }}">
                        <input type="text" id="bgColorText" name="background_color" class="dif-input" value="{{ $bgColorVal }}">
                    </div>
                </div>
            </div>
        </div>

        <div class="dif-card">
            <div class="dif-sec-head">
                <i class="fa-solid fa-link"></i>
                <span>Destination Link &amp; Visibility Controls</span>
            </div>

            <div class="dif-field">
                <label for="iconTargetType">Target Type <span class="req">*</span></label>
                <select id="iconTargetType" name="target_type" class="dif-input" required>
                    <option value="internal" {{ $targetTypeVal === 'internal' ? 'selected' : '' }}>Internal — Website Page</option>
                    <option value="external" {{ $targetTypeVal === 'external' ? 'selected' : '' }}>External — Outside Website</option>
                </select>
                <small class="dif-help">Internal: আপনার ওয়েবসাইটের পেজ। External: অন্য ওয়েবসাইটের লিংক।</small>
            </div>

            <div class="dif-row-2">
                <div class="dif-field">
                    <label for="iconRouteInput">Laravel Route Name (Optional)</label>
                    <input type="text" id="iconRouteInput" name="route_name" class="dif-input" value="{{ $routeNameVal }}" placeholder="যেমন: user.recharge.index">
                </div>
                <div class="dif-field">
                    <label for="iconUrlInput">Direct URL / Path (Optional)</label>
                    <input type="text" id="iconUrlInput" name="url" class="dif-input" value="{{ $targetUrlVal }}" placeholder="যেমন: /recharge বা https://...">
                </div>
            </div>

            <div class="dif-row-3">
                <div class="dif-field">
                    <label for="iconSortOrder">Sort Order</label>
                    <input type="number" id="iconSortOrder" name="sort_order" min="0" class="dif-input" value="{{ $sortOrderVal }}">
                </div>
                <div class="dif-field">
                    <label>Show on Dashboard</label>
                    <div class="dif-switch-box">
                        <span>Visible</span>
                        <label class="dif-toggle">
                            <input type="hidden" name="show_on_dashboard" value="0">
                            <input type="checkbox" name="show_on_dashboard" value="1" {{ $showDashVal ? 'checked' : '' }}>
                            <span class="dif-slider"></span>
                        </label>
                    </div>
                </div>
                <div class="dif-field">
                    <label>Active Status</label>
                    <div class="dif-switch-box">
                        <span>Active</span>
                        <label class="dif-toggle">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ $isActiveVal ? 'checked' : '' }}>
                            <span class="dif-slider"></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="dif-actions">
                <button type="submit" class="dif-btn-save">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>{{ $isEdit ? 'Update Dashboard Icon' : 'Save Dashboard Icon' }}</span>
                </button>
                <a href="{{ $listUrl }}" class="dif-btn-cancel">Cancel</a>
            </div>
        </div>
    </div>

    <aside class="dif-sticky">
        <div class="dif-card">
            <div class="dif-sec-head">
                <i class="fa-solid fa-mobile-screen-button"></i>
                <span>Live User App Card Preview</span>
            </div>
            <div class="dif-phone-stage">
                <div class="dif-app-tile">
                    <span class="dif-tile-badge" id="previewBadgeTag" style="{{ $badgeTextVal ? '' : 'display:none;' }}">{{ $badgeTextVal }}</span>
                    <div class="dif-tile-circle" id="previewIconCircle" style="color: {{ $iconColorVal }}; background: {{ $bgColorVal }};">
                        <img id="previewIconImg" src="{{ $existingImg ?? '' }}" alt="Icon" style="{{ ($iconTypeVal === 'image' && $existingImg) ? 'display:block;' : 'display:none;' }}">
                        <i id="previewIconFa" class="{{ $iconClassVal }}" style="{{ ($iconTypeVal === 'image' && $existingImg) ? 'display:none;' : 'display:inline-block;' }}"></i>
                    </div>
                    <strong id="previewIconTitle">{{ $titleVal ?: 'Service Title' }}</strong>
                    <small id="previewIconSlug">{{ $slugVal ?: 'service-slug' }}</small>
                </div>
            </div>
        </div>
    </aside>
</div>

<style>
.dif-grid{display:grid;grid-template-columns:1fr;gap:18px}
@media(min-width:920px){.dif-grid{grid-template-columns:1.35fr .65fr;align-items:start}.dif-sticky{position:sticky;top:18px}}
.dif-main{display:flex;flex-direction:column;gap:16px}
.dif-card{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:20px;box-shadow:0 8px 24px rgba(15,23,42,.05)}
.dif-sec-head{display:flex;align-items:center;gap:8px;font-size:15px;font-weight:800;color:#0f172a;padding-bottom:12px;margin-bottom:15px;border-bottom:1.5px solid #f1f5f9}
.dif-sec-head i{color:#2563eb}
.dif-field{margin-bottom:13px}
.dif-field label{display:block;font-size:12.5px;font-weight:750;color:#1e293b;margin-bottom:6px}
.req{color:#e11d48}
.dif-input{width:100%;height:42px;padding:0 13px;border:1.5px solid #cbd5e1;border-radius:11px;font-size:13.5px;color:#0f172a;background:#fff;outline:none}
.dif-input:focus{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.14)}
.dif-row-2{display:grid;grid-template-columns:1fr;gap:12px}
.dif-row-3{display:grid;grid-template-columns:1fr;gap:12px}
@media(min-width:560px){.dif-row-2{grid-template-columns:1fr 1fr}.dif-row-3{grid-template-columns:repeat(3,1fr)}}
.dif-type-tabs{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.dif-radio-card{display:flex;align-items:center;gap:8px;padding:11px 13px;border:1.5px solid #cbd5e1;border-radius:12px;cursor:pointer;font-size:13px;font-weight:750}
.dif-radio-card input{accent-color:#2563eb}
.dif-preset-icons{display:flex;flex-wrap:wrap;gap:7px;margin-top:9px}
.dif-preset-btn{width:36px;height:36px;border-radius:10px;border:1px solid #cbd5e1;background:#f8fafc;color:#1e293b;cursor:pointer;font-size:15px}
.dif-preset-btn:hover{background:#eff6ff;border-color:#2563eb;color:#2563eb}
.dif-drop{border:2px dashed #93c5fd;border-radius:13px;background:#f8fafc;padding:18px;text-align:center;cursor:pointer}
.dif-drop i{font-size:24px;color:#2563eb;display:block;margin-bottom:5px}
.dif-drop strong{font-size:13px;color:#0f172a}
.dif-hidden{display:none}
.dif-color-row{display:flex;align-items:center;gap:8px}
.dif-color-row input[type=color]{width:44px;height:42px;border:1.5px solid #cbd5e1;border-radius:10px;padding:2px;cursor:pointer}
.dif-switch-box{height:42px;padding:0 12px;border:1.5px solid #cbd5e1;border-radius:11px;background:#f8fafc;display:flex;align-items:center;justify-content:space-between;font-size:13px;font-weight:750}
.dif-toggle{position:relative;display:inline-block;width:44px;height:24px}
.dif-toggle input[type=checkbox]{opacity:0;width:0;height:0}
.dif-slider{position:absolute;cursor:pointer;inset:0;background:#cbd5e1;border-radius:999px;transition:.2s}
.dif-slider:before{position:absolute;content:"";height:18px;width:18px;left:3px;bottom:3px;background:#fff;border-radius:50%;transition:.2s}
.dif-toggle input[type=checkbox]:checked+.dif-slider{background:#10b981}
.dif-toggle input[type=checkbox]:checked+.dif-slider:before{transform:translateX(20px)}
.dif-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:8px}
.dif-btn-save{flex:1;min-width:180px;height:45px;border:0;border-radius:12px;background:linear-gradient(135deg,#2563eb 0%,#1d4ed8 100%);color:#fff;font-size:14px;font-weight:800;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:8px}
.dif-btn-cancel{height:45px;padding:0 18px;border-radius:12px;border:1.5px solid #cbd5e1;background:#fff;color:#334155;font-size:13.5px;font-weight:750;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}
.dif-phone-stage{background:linear-gradient(135deg,#f1f5f9 0%,#e2e8f0 100%);border-radius:16px;padding:28px 18px;display:flex;justify-content:center}
.dif-app-tile{position:relative;width:148px;background:#fff;border-radius:18px;padding:18px 12px 15px;text-align:center;box-shadow:0 12px 26px rgba(15,23,42,.1);border:1px solid #e2e8f0}
.dif-tile-badge{position:absolute;top:8px;right:8px;background:#ef4444;color:#fff;font-size:9.5px;font-weight:850;padding:2px 6px;border-radius:999px}
.dif-tile-circle{width:58px;height:58px;margin:0 auto 10px;border-radius:16px;display:flex;align-items:center;justify-content:center;font-size:26px;overflow:hidden}
.dif-tile-circle img{width:100%;height:100%;object-fit:cover}
.dif-app-tile strong{display:block;font-size:13.5px;font-weight:800;color:#0f172a}
.dif-app-tile small{display:block;font-size:11px;color:#64748b;margin-top:2px;font-family:monospace}
.dif-help{display:block;margin-top:6px;color:#64748b;font-size:11.5px;line-height:1.5}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const titleInp=document.getElementById('iconTitleInput');
    const slugInp=document.getElementById('iconSlugInput');
    const badgeInp=document.getElementById('iconBadgeInput');
    const classInp=document.getElementById('iconClassInput');
    const iconColorPicker=document.getElementById('iconColorPicker');
    const iconColorText=document.getElementById('iconColorText');
    const bgColorPicker=document.getElementById('bgColorPicker');
    const bgColorText=document.getElementById('bgColorText');
    const prevTitle=document.getElementById('previewIconTitle');
    const prevSlug=document.getElementById('previewIconSlug');
    const prevBadge=document.getElementById('previewBadgeTag');
    const prevCircle=document.getElementById('previewIconCircle');
    const prevFa=document.getElementById('previewIconFa');
    const prevImg=document.getElementById('previewIconImg');
    const faPanel=document.getElementById('faInputPanel');
    const imgPanel=document.getElementById('imgInputPanel');

    titleInp?.addEventListener('input',function(){if(prevTitle)prevTitle.textContent=this.value.trim()||'Service Title'});
    slugInp?.addEventListener('input',function(){if(prevSlug)prevSlug.textContent=this.value.trim()||'service-slug'});
    badgeInp?.addEventListener('input',function(){const v=this.value.trim();if(prevBadge){prevBadge.textContent=v;prevBadge.style.display=v?'':'none'}});
    classInp?.addEventListener('input',function(){if(prevFa)prevFa.className=this.value.trim()||'fas fa-icons'});

    document.querySelectorAll('.dif-preset-btn').forEach(btn=>btn.addEventListener('click',function(){
        const ic=this.getAttribute('data-icon');if(classInp)classInp.value=ic;if(prevFa)prevFa.className=ic;
    }));

    iconColorPicker?.addEventListener('input',function(){if(iconColorText)iconColorText.value=this.value;if(prevCircle)prevCircle.style.color=this.value});
    iconColorText?.addEventListener('input',function(){if(iconColorPicker)iconColorPicker.value=this.value;if(prevCircle)prevCircle.style.color=this.value});
    bgColorPicker?.addEventListener('input',function(){if(bgColorText)bgColorText.value=this.value;if(prevCircle)prevCircle.style.background=this.value});
    bgColorText?.addEventListener('input',function(){if(bgColorPicker)bgColorPicker.value=this.value;if(prevCircle)prevCircle.style.background=this.value});

    document.querySelectorAll('input[name="icon_type"]').forEach(radio=>radio.addEventListener('change',function(){
        const isImg=this.value==='image';
        if(faPanel)faPanel.style.display=isImg?'none':'';
        if(imgPanel)imgPanel.style.display=isImg?'':'none';
        if(!isImg){if(prevImg)prevImg.style.display='none';if(prevFa)prevFa.style.display='inline-block'}
        else if(prevImg&&prevImg.getAttribute('src')){prevImg.style.display='block';if(prevFa)prevFa.style.display='none'}
    }));

    const drop=document.getElementById('iconDropZone');
    const fileInp=document.getElementById('iconImageFile');
    const fileName=document.getElementById('iconFileName');
    drop?.addEventListener('click',()=>fileInp?.click());
    fileInp?.addEventListener('change',function(){
        const f=this.files&&this.files[0];if(!f)return;
        if(fileName)fileName.textContent=f.name;
        const reader=new FileReader();
        reader.onload=function(e){if(prevImg){prevImg.src=e.target.result;prevImg.style.display='block'}if(prevFa)prevFa.style.display='none'};
        reader.readAsDataURL(f);
    });
});
</script>
