{{-- Ticket design (ticket POS → Design). Left: template, colours, pictures and what each
     ticket shows. Right: a live preview of a sample ticket (design/preview), redrawn as you
     change things. Saved by EventTicketManageController@saveDesign. --}}
@php
    $design = \App\Services\EventTicketDesign::for($settings, $event);
    $previewUrl = route('admin.events.tickets.design.preview', $evKey);
@endphp
<style>
    .dz-templates { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
    .dz-tpl { position: relative; border: 2px solid var(--border); border-radius: 12px; padding: 10px; background: var(--white); cursor: pointer; margin: 0; }
    .dz-tpl input { position: absolute; opacity: 0; pointer-events: none; }
    .dz-tpl:has(input:checked) { border-color: var(--maroon); box-shadow: 0 0 0 3px rgba(var(--primary-rgb), .12); }
    .dz-tpl .nm { font-weight: 700; font-size: .9rem; margin-top: 8px; }
    .dz-tpl .ht { font-size: .75rem; color: var(--muted); line-height: 1.3; }
    .dz-thumb { height: 58px; border-radius: 6px; overflow: hidden; display: flex; border: 1px solid #ddd; }
    .dz-thumb .a { background: var(--dz-accent); } .dz-thumb .w { background: #fff; } .dz-thumb .s { background: color-mix(in srgb, var(--dz-accent) 14%, #fff); }
    .dz-thumb.classic .a { flex: 1; } .dz-thumb.classic .w { width: 30%; border-left: 2px dashed var(--dz-accent); }
    .dz-thumb.banner { flex-direction: column; } .dz-thumb.banner .a { height: 40%; } .dz-thumb.banner .w { flex: 1; } .dz-thumb.banner .s { height: 18%; border-top: 2px dashed var(--dz-accent); }
    .dz-thumb.minimal .a { width: 6px; } .dz-thumb.minimal .w { flex: 1; } .dz-thumb.minimal .w + .w { flex: 0 0 28%; border-left: 2px dashed #ccc; }
    .dz-pic { display: flex; gap: 12px; align-items: center; }
    .dz-pic img { width: 86px; height: 56px; object-fit: contain; border: 1px solid var(--border); border-radius: 8px; background: #f8f8f8; }
    .dz-preview { position: sticky; top: 90px; }
    .dz-frame { width: 100%; height: 560px; border: 1px solid var(--border); border-radius: 14px; background: #F6F4F1; }
    .dz-seg { display: inline-flex; border: 1.5px solid var(--border); border-radius: 99px; overflow: hidden; }
    .dz-seg button { border: 0; background: var(--white); padding: 6px 14px; font-weight: 600; font-size: .85rem; color: var(--text-secondary); }
    .dz-seg button.on { background: var(--maroon); color: #fff; }
    @media (max-width: 640px) { .dz-templates { grid-template-columns: 1fr; } }
</style>
<form method="POST" action="{{ route('admin.events.tickets.design', $evKey) }}" enctype="multipart/form-data" id="designForm">
    @csrf
    <div class="row g-3">
        <div class="col-xl-5">
            <div class="et-card"><div class="hd"><h2>Template</h2></div><div class="bd">
                <div class="dz-templates" style="--dz-accent: {{ $design['accent'] }};" id="dzTemplates">
                    @foreach(\App\Services\EventTicketDesign::TEMPLATES as $key => $tpl)
                        <label class="dz-tpl">
                            <input type="radio" name="template" value="{{ $key }}" @checked($design['template'] === $key)>
                            <div class="dz-thumb {{ $key }}">
                                @if($key === 'classic')<div class="a"></div><div class="w"></div>
                                @elseif($key === 'banner')<div class="a"></div><div class="w"></div><div class="s"></div>
                                @else<div class="a"></div><div class="w"></div><div class="w"></div>@endif
                            </div>
                            <div class="nm">{{ $tpl['label'] }}</div>
                            <div class="ht">{{ $tpl['hint'] }}</div>
                        </label>
                    @endforeach
                </div>
            </div></div>

            <div class="et-card"><div class="hd"><h2>Colours and text</h2></div><div class="bd row g-3">
                <div class="col-sm-6"><label class="form-label">Ticket colour</label><input class="form-control form-control-color w-100" type="color" name="ticket_color" value="{{ $design['accent'] }}"></div>
                <div class="col-sm-6"><label class="form-label">Text on the colour</label><select class="form-select" name="text_tone">
                    <option value="auto" @selected($design['text_tone'] === 'auto')>Automatic</option>
                    <option value="light" @selected($design['text_tone'] === 'light')>White</option>
                    <option value="dark" @selected($design['text_tone'] === 'dark')>Black</option>
                </select></div>
                <div class="col-12"><label class="form-label">Heading</label><input class="form-control" name="title" value="{{ $design['title'] }}" maxlength="120" placeholder="{{ $event->event_name }}"><div class="help">Empty = the event name.</div></div>
                <div class="col-12"><label class="form-label">Line under the heading</label><input class="form-control" name="subtitle" value="{{ $design['subtitle'] }}" maxlength="160" placeholder="Gala dinner and cultural night"></div>
                <div class="col-12"><label class="form-label">Note printed on each ticket</label><input class="form-control" name="ticket_note" value="{{ $design['note'] }}" maxlength="255" placeholder="Doors open 5:30 PM · Free parking at the back"></div>
                <div class="col-12"><label class="form-label">Fine print</label><input class="form-control" name="fine_print" value="{{ $design['fine_print'] }}" maxlength="255"></div>
            </div></div>

            <div class="et-card"><div class="hd"><h2>Logo and background</h2></div><div class="bd row g-3">
                <div class="col-12">
                    <label class="form-label">Logo</label>
                    <div class="d-flex gap-3 flex-wrap mb-2">
                        @foreach(['temple' => 'Temple logo', 'custom' => 'My own logo', 'none' => 'No logo'] as $k => $l)
                            <div class="form-check"><input class="form-check-input" type="radio" name="logo_mode" value="{{ $k }}" id="lm{{ $k }}" @checked($design['logo_mode'] === $k)><label class="form-check-label" for="lm{{ $k }}">{{ $l }}</label></div>
                        @endforeach
                    </div>
                    <div class="dz-pic">
                        @if($design['logo_path'])<img src="{{ asset($design['logo_path']) }}" alt="Current logo">@endif
                        <div class="flex-fill">
                            <input class="form-control form-control-sm" type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp">
                            <div class="help">PNG with a see-through background works best. Choosing a file switches to "My own logo".</div>
                            @if($design['logo_path'])<div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="rmLogo"><label class="form-check-label small" for="rmLogo">Remove my logo</label></div>@endif
                        </div>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label">Background picture</label>
                    <div class="dz-pic">
                        @if($design['background_path'])<img src="{{ asset($design['background_path']) }}" alt="Current background" style="object-fit:cover;">@endif
                        <div class="flex-fill">
                            <input class="form-control form-control-sm" type="file" name="background" accept="image/png,image/jpeg,image/webp">
                            <div class="help">Fills the coloured part of the ticket, e.g. the temple or the event flyer. Wide pictures work best.</div>
                            @if($design['background_path'])<div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_background" value="1" id="rmBg"><label class="form-check-label small" for="rmBg">Remove the background</label></div>@endif
                        </div>
                    </div>
                </div>
                <div class="col-12"><label class="form-label">Darken the picture so text stands out: <span id="dimVal">{{ $design['background_dim'] }}</span>%</label><input type="range" class="form-range" name="background_dim" min="0" max="85" step="5" value="{{ $design['background_dim'] }}"></div>
                <div class="col-12 help" id="dzFileHint" hidden><i class="bi bi-info-circle"></i> Press <strong>Save design</strong> to upload the new picture and see it in the preview.</div>
            </div></div>

            <div class="et-card"><div class="hd"><h2>Show on each ticket</h2></div><div class="bd">
                <div class="row g-2">
                    @foreach(\App\Services\EventTicketDesign::SHOW_FIELDS as $field => $label)
                        <div class="col-sm-6"><div class="form-check form-switch"><input type="hidden" name="{{ $field }}" value="0"><input class="form-check-input" type="checkbox" name="{{ $field }}" value="1" id="sf{{ $field }}" @checked($design[$field])><label class="form-check-label" for="sf{{ $field }}">{{ $label }}</label></div></div>
                    @endforeach
                </div>
                <div class="help mt-2">Every ticket always shows its ticket number and QR code.</div>
            </div></div>

            <div class="et-card"><div class="hd"><h2>Counter printing</h2></div><div class="bd">
                <label class="form-label">What the ticket counter prints after a sale</label>
                <select class="form-select" name="counter_print">
                    @foreach(\App\Services\EventTicketDesign::PRINT_FORMATS as $k => $l)<option value="{{ $k }}" @selected($design['counter_print'] === $k)>{{ $l }}</option>@endforeach
                </select>
                <div class="help">The print window can switch between the two each time.</div>
            </div></div>
            <div class="mb-4"><button class="btn btn-maroon btn-lg w-100"><i class="bi bi-check2-circle"></i> Save design</button></div>
        </div>

        <div class="col-xl-7">
            <div class="dz-preview">
                <div class="et-card mb-0"><div class="hd">
                    <h2>Preview</h2>
                    <div class="d-flex gap-2 align-items-center flex-wrap">
                        <div class="dz-seg" id="dzMedium"><button type="button" class="on" data-medium="screen">Ticket</button><button type="button" data-medium="thermal">Receipt printer</button></div>
                        <a class="btn btn-sm btn-outline-secondary" id="dzPdf" target="_blank" href="{{ $previewUrl }}?medium=pdf"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
                    </div>
                </div><div class="bd">
                    <iframe class="dz-frame" id="dzFrame" src="{{ $previewUrl }}" title="Ticket preview"></iframe>
                    <div class="help mt-2">A sample ticket with this event's details. Real tickets show the buyer's name, ticket number and their own QR code.</div>
                </div></div>
            </div>
        </div>
    </div>
</form>
@push('scripts')
<script>
(function () {
    const form = document.getElementById('designForm');
    const frame = document.getElementById('dzFrame');
    const pdf = document.getElementById('dzPdf');
    const base = {!! json_encode($previewUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    let medium = 'screen', timer = null;
    function query(m) {
        const q = new URLSearchParams();
        new FormData(form).forEach(function (v, k) { if (k !== '_token' && !(v instanceof File)) { q.set(k, v); } });
        q.set('medium', m);
        return q.toString();
    }
    function refresh() {
        clearTimeout(timer);
        timer = setTimeout(function () { frame.src = base + '?' + query(medium); pdf.href = base + '?' + query('pdf'); }, 300);
    }
    form.addEventListener('input', function (e) {
        if (e.target.name === 'background_dim') { document.getElementById('dimVal').textContent = e.target.value; }
        if (e.target.type === 'color') { document.getElementById('dzTemplates').style.setProperty('--dz-accent', e.target.value); }
        refresh();
    });
    form.addEventListener('change', function (e) {
        if (e.target.type === 'file') {
            document.getElementById('dzFileHint').hidden = false;
            if (e.target.name === 'logo' && e.target.files.length) { document.getElementById('lmcustom').checked = true; }
            return;
        }
        refresh();
    });
    document.querySelectorAll('#dzMedium button').forEach(function (b) {
        b.addEventListener('click', function () {
            medium = b.dataset.medium;
            document.querySelectorAll('#dzMedium button').forEach(function (x) { x.classList.toggle('on', x === b); });
            refresh();
        });
    });
    refresh();
})();
</script>
@endpush
