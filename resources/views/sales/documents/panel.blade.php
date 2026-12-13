{{-- Documents panel on a booking: folders by category, upload (drag and drop), preview, download, replace, delete. --}}
@php
    $categories = \App\Support\Lookup::options('document_categories');
    $visible = $documents->whereNotIn('category', \App\Models\Document::INTERNAL_CATEGORIES);
    $grouped = $visible->groupBy('category');
@endphp

@perm('document', 'create')
    <form method="POST" action="{{ route('sales.documents.store', $owner->id) }}" enctype="multipart/form-data" class="dropzone-form" data-dropzone>
        @csrf
        <label class="dropzone">
            <input type="file" name="files[]" multiple accept="{{ collect(explode(',', (string) setting('upload_allowed_types')))->map(fn ($t) => trim($t))->merge(\App\Services\Documents\DocumentService::RECEIPT_TYPES)->unique()->map(fn ($t) => '.'.$t)->implode(',') }}" data-drop-input>
            <x-icon name="upload" />
            <strong>Drop files here or click to choose</strong>
            <small>{{ strtoupper((string) setting('upload_allowed_types')) }} · up to {{ setting('upload_max_mb') }} MB each · Payment receipts may also be Word or any image</small>
            <span class="drop-progress" hidden><span class="progress-track"><span class="progress-fill"></span></span><span class="drop-plane"><x-icon name="plane" /></span></span>
            <span class="drop-names muted" data-drop-names></span>
        </label>
        <div class="row">
            <label class="c-filter"><span>Folder</span>
                <select name="category">
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <x-button type="submit" icon="upload">Upload</x-button>
        </div>
        @error('files')<span class="c-form-error">{{ $message }}</span>@enderror
        @error('files.*')<span class="c-form-error">{{ $message }}</span>@enderror
    </form>
@endperm

@if ($visible->isEmpty())
    <x-empty-state title="No documents yet" text="Passports, visas, e-tickets, receipts and supplier invoices appear here in folders." />
@else
    @foreach ($categories as $key => $label)
        @continue(! $grouped->has($key))
        <h3 class="folder-title"><x-icon name="file" /> {{ $label }} <span class="tab-count">{{ $grouped[$key]->count() }}</span></h3>
        <div class="doc-grid" data-anim-stagger="pop">
            @foreach ($grouped[$key] as $document)
                <article @class(['doc-card', 'thumb-pop' => session('documents_added')])>
                    <a class="doc-thumb" href="{{ route('sales.documents.preview', $document->id) }}" target="_blank" rel="noopener" data-no-bar
                       data-doc-preview="{{ $document->isImage() ? 'image' : ($document->isPdf() ? 'pdf' : '') }}" data-doc-name="{{ $document->original_name }}">
                        @if ($document->isImage())
                            <img src="{{ route('sales.documents.preview', $document->id) }}" alt="" loading="lazy">
                        @else
                            <x-icon :name="$document->isPdf() ? 'file' : 'paperclip'" />
                        @endif
                    </a>
                    <div class="doc-meta">
                        <strong title="{{ $document->original_name }}">{{ \Illuminate\Support\Str::limit($document->original_name, 28) }}</strong>
                        <small>{{ strtoupper(pathinfo($document->original_name, PATHINFO_EXTENSION)) }} · {{ $document->humanSize() }}</small>
                        <small>{{ $document->uploader?->name }} · {{ fmt_datetime($document->created_at) }}</small>
                    </div>
                    <div class="c-row-actions">
                        <a class="secondary-button btn-sm" href="{{ route('sales.documents.show', $document->id) }}" data-no-bar>Download</a>
                        @perm('document', 'edit')
                            <a class="secondary-button btn-sm" href="{{ route('sales.documents.edit', $document->id) }}">Replace</a>
                        @endperm
                        @perm('document', 'delete')
                            <a class="secondary-button btn-sm is-danger" href="{{ route('sales.documents.delete', $document->id) }}">Delete</a>
                        @endperm
                    </div>
                </article>
            @endforeach
        </div>
    @endforeach
@endif

@once
    {{-- Preview opens with a soft zoom (dialog[open] in animations.css); other file types download instead. --}}
    <x-modal id="doc-preview" title="Preview" :wide="true">
        <div data-doc-preview-body></div>
    </x-modal>
    @push('scripts')
        <script>
            /* Preview images and PDFs in place. */
            document.addEventListener('click', function (e) {
                var link = e.target.closest('[data-doc-preview]');
                var kind = link && link.getAttribute('data-doc-preview');
                var dialog = document.getElementById('doc-preview');
                if (!kind || !dialog || !dialog.showModal || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
                e.preventDefault();
                var body = dialog.querySelector('[data-doc-preview-body]');
                var media = document.createElement(kind === 'image' ? 'img' : 'iframe');
                media.className = 'doc-preview-media' + (kind === 'pdf' ? ' doc-preview-frame' : '');
                media.src = link.href;
                if (kind === 'image') { media.alt = link.getAttribute('data-doc-name') || ''; } else { media.title = link.getAttribute('data-doc-name') || 'Document'; }
                body.replaceChildren(media);
                dialog.querySelector('h2').textContent = link.getAttribute('data-doc-name') || 'Preview';
                dialog.showModal();
            });
            document.getElementById('doc-preview')?.addEventListener('close', function () {
                this.querySelector('[data-doc-preview-body]').replaceChildren();
            });
        </script>
        <script>
            /* Upload zone: pulses on drag-over; a plane trails along the progress bar while the files upload. */
            document.querySelectorAll('[data-dropzone]').forEach(function (form) {
                var zone = form.querySelector('.dropzone');
                var input = form.querySelector('[data-drop-input]');
                var names = form.querySelector('[data-drop-names]');
                ['dragenter', 'dragover'].forEach(function (type) { zone.addEventListener(type, function (e) { e.preventDefault(); zone.classList.add('is-over'); }); });
                ['dragleave', 'drop'].forEach(function (type) { zone.addEventListener(type, function () { zone.classList.remove('is-over'); }); });
                zone.addEventListener('drop', function (e) { e.preventDefault(); input.files = e.dataTransfer.files; input.dispatchEvent(new Event('change')); });
                input.addEventListener('change', function () { names.textContent = Array.prototype.map.call(input.files, function (f) { return f.name; }).join(', '); });
                form.addEventListener('submit', function (e) {
                    if (!input.files.length || !window.XMLHttpRequest) { return; }
                    e.preventDefault();
                    var bar = form.querySelector('.drop-progress');
                    var fill = bar.querySelector('.progress-fill');
                    var plane = bar.querySelector('.drop-plane');
                    bar.hidden = false;
                    fill.classList.add('is-in');
                    var xhr = new XMLHttpRequest();
                    xhr.open('POST', form.action);
                    xhr.upload.addEventListener('progress', function (ev) {
                        if (!ev.lengthComputable) { return; }
                        var p = ev.loaded / ev.total;
                        fill.style.transform = 'scaleX(' + p + ')';
                        plane.style.left = (p * 100) + '%';
                    });
                    xhr.addEventListener('load', function () { window.location.href = xhr.responseURL || window.location.href; window.location.reload(); });
                    xhr.addEventListener('error', function () { form.submit(); });
                    xhr.send(new FormData(form));
                });
            });
        </script>
    @endpush
@endonce
