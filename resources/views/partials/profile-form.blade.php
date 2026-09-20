<div class="card form-full">
    <h3 style="margin-top:0">{{ __('ui.profile_details') }}</h3>
    <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <label>{{ __('ui.photo') }}</label>
        <div style="display:flex;align-items:center;gap:1rem;margin-bottom:.5rem">
            <img id="profilePhotoPreview" src="{{ $user->photoUrl() }}" alt="" style="width:64px;height:64px;border-radius:50%;object-fit:cover;border:1px solid var(--border);{{ $user->photoUrl() ? '' : 'display:none' }}">
            <span id="profilePhotoInitial" class="avatar" style="width:64px;height:64px;font-size:1.4rem;{{ $user->photoUrl() ? 'display:none' : '' }}">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
            <div style="flex:1;min-width:0">
                <input type="file" name="photo" id="profilePhotoInput" accept="image/png,image/jpeg,image/webp,image/gif">
                @if($user->photoUrl())
                    <label style="display:inline-flex;align-items:center;gap:.35rem;font-weight:normal;font-size:.82rem;margin-top:.4rem">
                        <input type="checkbox" name="remove_photo" id="profilePhotoRemove" value="1">
                        {{ __('ui.remove_photo') }}
                    </label>
                @endif
            </div>
        </div>
        @error('photo')<small class="badge">{{ $message }}</small>@enderror

        {{--
            Crop modal: opens on file-select instead of previewing the raw
            file directly, since a plain `object-fit:cover` circle silently
            crops off whatever the browser decides doesn't fit — this lets
            the user drag/zoom to choose WHICH part of the photo survives
            before it's ever uploaded. "Use this photo" renders the chosen
            crop to a canvas, turns it into a real file (via toBlob), and
            substitutes it into the real file input (DataTransfer) so the
            form still submits a normal multipart file upload — the server
            side (ProfileController::update) needs no changes at all.
        --}}
        <div id="photoCropOverlay" class="photo-crop-overlay" hidden>
            <div class="photo-crop-box">
                <h4 style="margin:0 0 .75rem">{{ __('ui.photo') }}</h4>
                <div class="photo-crop-stage" id="photoCropStage">
                    <canvas id="photoCropCanvas"></canvas>
                    <div class="photo-crop-ring"></div>
                </div>
                <input type="range" id="photoCropZoom" min="1" max="3" step="0.01" value="1">
                <div style="display:flex;justify-content:flex-end;gap:.5rem;margin-top:1rem">
                    <button type="button" class="btn btn-sm btn-ghost" id="photoCropCancel">{{ __('ui.cancel') }}</button>
                    <button type="button" class="btn btn-sm" id="photoCropConfirm">{{ __('ui.use_this_photo') }}</button>
                </div>
            </div>
        </div>

        <script>
            (function () {
                var input = document.getElementById('profilePhotoInput');
                var preview = document.getElementById('profilePhotoPreview');
                var initial = document.getElementById('profilePhotoInitial');
                var removeBox = document.getElementById('profilePhotoRemove');
                var overlay = document.getElementById('photoCropOverlay');
                var stage = document.getElementById('photoCropStage');
                var canvas = document.getElementById('photoCropCanvas');
                var zoomRange = document.getElementById('photoCropZoom');
                var cancelBtn = document.getElementById('photoCropCancel');
                var confirmBtn = document.getElementById('photoCropConfirm');
                if (!input || !preview || !overlay || !canvas) return;

                var OUTPUT_SIZE = 320;
                var ctx = canvas.getContext('2d');
                var img = new Image();
                var scale = 1, minScale = 1, offsetX = 0, offsetY = 0;
                var dragging = false, dragStartX = 0, dragStartY = 0, startOffsetX = 0, startOffsetY = 0;

                canvas.width = OUTPUT_SIZE;
                canvas.height = OUTPUT_SIZE;

                function clampOffset() {
                    var w = img.width * scale, h = img.height * scale;
                    var minX = Math.min(0, OUTPUT_SIZE - w), minY = Math.min(0, OUTPUT_SIZE - h);
                    offsetX = Math.max(minX, Math.min(0, offsetX));
                    offsetY = Math.max(minY, Math.min(0, offsetY));
                }

                function draw() {
                    clampOffset();
                    ctx.clearRect(0, 0, OUTPUT_SIZE, OUTPUT_SIZE);
                    ctx.drawImage(img, offsetX, offsetY, img.width * scale, img.height * scale);
                }

                function cropperFailed(message) {
                    overlay.hidden = true;
                    input.value = '';
                    window.alert(message);
                }

                function openCropper(file) {
                    var reader = new FileReader();
                    reader.onerror = function () {
                        cropperFailed('{{ __('ui.photo_read_failed') }}');
                    };
                    reader.onload = function (e) {
                        img.onerror = function () {
                            cropperFailed('{{ __('ui.photo_load_failed') }}');
                        };
                        img.onload = function () {
                            // A handful of images load "successfully" (this
                            // fires) but aren't actually drawable: an SVG
                            // with no intrinsic width/height reports 0x0
                            // here, which turns every calculation below into
                            // NaN/Infinity and would otherwise leave the
                            // canvas silently black with the modal stuck
                            // open and no way forward for the user.
                            if (!img.width || !img.height) {
                                cropperFailed('{{ __('ui.photo_load_failed') }}');
                                return;
                            }

                            // decode() guarantees the bitmap is FULLY decoded
                            // before drawImage runs. Relying on onload alone
                            // can — for some large/progressive JPEGs, in
                            // some browsers — paint before decoding
                            // finishes, drawing a blank/black frame. Not
                            // every browser supports decode(), so fall back
                            // to drawing immediately when it's unavailable.
                            var ready = img.decode ? img.decode().catch(function () {}) : Promise.resolve();

                            ready.then(function () {
                                try {
                                    minScale = Math.max(OUTPUT_SIZE / img.width, OUTPUT_SIZE / img.height);
                                    scale = minScale;
                                    offsetX = (OUTPUT_SIZE - img.width * scale) / 2;
                                    offsetY = (OUTPUT_SIZE - img.height * scale) / 2;
                                    zoomRange.min = minScale;
                                    zoomRange.max = minScale * 4;
                                    zoomRange.step = (zoomRange.max - minScale) / 100 || 0.01;
                                    zoomRange.value = scale;
                                    draw();
                                    overlay.hidden = false;
                                } catch (err) {
                                    cropperFailed('{{ __('ui.photo_load_failed') }}');
                                }
                            });
                        };
                        img.src = e.target.result;
                    };
                    reader.readAsDataURL(file);
                }

                // Restricted to formats every browser can reliably decode AND
                // draw onto a <canvas>. Formats outside this list (SVG, HEIC/
                // HEIF from iPhones, BMP, TIFF, AVIF...) vary wildly by
                // browser — some fire onload with a 0x0 image, some decode
                // "successfully" but paint solid black on canvas, and a few
                // don't load at all — so they're rejected up front with a
                // clear message instead of silently producing a broken
                // cropper for the user to get stuck on.
                var SUPPORTED_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

                input.addEventListener('change', function () {
                    var file = input.files && input.files[0];
                    if (!file) return;
                    if (SUPPORTED_TYPES.indexOf(file.type) === -1) {
                        cropperFailed('{{ __('ui.photo_unsupported_type') }}');
                        return;
                    }
                    if (removeBox) removeBox.checked = false;
                    openCropper(file);
                });

                zoomRange.addEventListener('input', function () {
                    var newScale = parseFloat(zoomRange.value);
                    // Zoom around the stage's current center so the ring keeps
                    // framing roughly the same spot instead of jumping.
                    var cx = OUTPUT_SIZE / 2, cy = OUTPUT_SIZE / 2;
                    var imgX = (cx - offsetX) / scale, imgY = (cy - offsetY) / scale;
                    scale = newScale;
                    offsetX = cx - imgX * scale;
                    offsetY = cy - imgY * scale;
                    draw();
                });

                function pointerPos(e) {
                    var t = e.touches ? e.touches[0] : e;
                    var rect = canvas.getBoundingClientRect();
                    return { x: t.clientX - rect.left, y: t.clientY - rect.top };
                }

                function dragStart(e) {
                    dragging = true;
                    var p = pointerPos(e);
                    dragStartX = p.x; dragStartY = p.y;
                    startOffsetX = offsetX; startOffsetY = offsetY;
                    e.preventDefault();
                }
                function dragMove(e) {
                    if (!dragging) return;
                    var p = pointerPos(e);
                    offsetX = startOffsetX + (p.x - dragStartX);
                    offsetY = startOffsetY + (p.y - dragStartY);
                    draw();
                    e.preventDefault();
                }
                function dragEnd() { dragging = false; }

                canvas.addEventListener('mousedown', dragStart);
                window.addEventListener('mousemove', dragMove);
                window.addEventListener('mouseup', dragEnd);
                canvas.addEventListener('touchstart', dragStart, { passive: false });
                canvas.addEventListener('touchmove', dragMove, { passive: false });
                canvas.addEventListener('touchend', dragEnd);

                cancelBtn.addEventListener('click', function () {
                    overlay.hidden = true;
                    input.value = '';
                });

                confirmBtn.addEventListener('click', function () {
                    canvas.toBlob(function (blob) {
                        if (!blob) return;
                        var croppedFile = new File([blob], 'avatar.png', { type: 'image/png' });
                        var dt = new DataTransfer();
                        dt.items.add(croppedFile);
                        input.files = dt.files;

                        var url = URL.createObjectURL(blob);
                        preview.src = url;
                        preview.style.display = '';
                        if (initial) initial.style.display = 'none';

                        overlay.hidden = true;
                    }, 'image/png');
                });
            })();
        </script>

        <style>
            /*
             * :not([hidden]) matters here, not just display:flex — an
             * author-stylesheet rule always wins over the browser's default
             * [hidden]{display:none}, regardless of specificity (origin
             * order beats specificity in the cascade). Without this guard
             * the modal renders open on every page load, before any photo
             * is ever chosen, showing nothing but its own empty black
             * canvas.
             */
            .photo-crop-overlay:not([hidden]){ position:fixed; inset:0; background:rgba(15,23,20,.6); z-index:200;
                                  display:flex; align-items:center; justify-content:center; padding:1rem; }
            .photo-crop-box{ background:var(--surface); border-radius:16px; padding:1.25rem; box-shadow:var(--shadow-lg);
                              max-width:360px; width:100%; }
            .photo-crop-stage{ position:relative; width:100%; aspect-ratio:1/1; border-radius:12px; overflow:hidden;
                                background:#111; touch-action:none; }
            .photo-crop-stage canvas{ width:100%; height:100%; display:block; cursor:grab; }
            .photo-crop-ring{ position:absolute; inset:0; border-radius:50%; box-shadow:0 0 0 999px rgba(0,0,0,.45);
                               pointer-events:none; }
            #photoCropZoom{ width:100%; margin-top:.85rem; }
        </style>

        <label>{{ __('ui.name') }}</label>
        <input name="name" value="{{ old('name', $user->name) }}" required>
        @error('name')<small class="badge">{{ $message }}</small>@enderror

        <label>{{ __('ui.email') }}</label>
        <input type="email" name="email" value="{{ old('email', $user->email) }}">
        @error('email')<small class="badge">{{ $message }}</small>@enderror

        <label>{{ __('ui.phone') }}</label>
        <input name="phone" value="{{ old('phone', $user->phone) }}">
        @error('phone')<small class="badge">{{ $message }}</small>@enderror

        <button type="submit" class="btn" style="margin-top:1.25rem">{{ __('ui.update_profile') }}</button>
    </form>
</div>

<div class="card form-full">
    <h3 style="margin-top:0">{{ __('ui.change_password') }}</h3>
    <form method="POST" action="{{ route('profile.password') }}">
        @csrf
        @method('PUT')

        <label>{{ __('ui.current_password') }}</label>
        <input type="password" name="current_password" autocomplete="current-password" required>
        @error('current_password')<small class="badge">{{ $message }}</small>@enderror

        <label>{{ __('ui.new_password') }}</label>
        <input type="password" name="password" autocomplete="new-password" required>
        @error('password')<small class="badge">{{ $message }}</small>@enderror

        <label>{{ __('ui.confirm_password') }}</label>
        <input type="password" name="password_confirmation" autocomplete="new-password" required>

        <button type="submit" class="btn" style="margin-top:1.25rem">{{ __('ui.change_password') }}</button>
    </form>
</div>
