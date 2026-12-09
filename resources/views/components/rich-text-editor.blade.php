@props(['name', 'value' => '', 'id' => null])

@php($editorId = $id ?: $name . '-editor')
<div class="rich-text-editor" data-rich-text-editor>
    <div class="rich-text-toolbar" role="toolbar" aria-label="Format teks">
        <select data-format-block aria-label="Gaya paragraf">
            <option value="P">Paragraf</option><option value="H2">Judul 2</option><option value="H3">Judul 3</option><option value="H4">Judul 4</option><option value="BLOCKQUOTE">Kutipan</option>
        </select>
        <button type="button" data-command="bold" title="Tebal"><strong>B</strong></button>
        <button type="button" data-command="italic" title="Miring"><em>I</em></button>
        <button type="button" data-command="underline" title="Garis bawah"><u>U</u></button>
        <button type="button" data-command="strikeThrough" title="Coret"><s>S</s></button>
        <span class="rich-text-divider"></span>
        <button type="button" data-command="justifyLeft" title="Rata kiri">≡ Kiri</button>
        <button type="button" data-command="justifyCenter" title="Rata tengah">≡ Tengah</button>
        <button type="button" data-command="justifyRight" title="Rata kanan">≡ Kanan</button>
        <button type="button" data-command="justifyFull" title="Rata kiri-kanan">≋ Rata</button>
        <span class="rich-text-divider"></span>
        <button type="button" data-command="insertUnorderedList" title="Daftar poin">• Daftar</button>
        <button type="button" data-command="insertOrderedList" title="Daftar bernomor">1. Daftar</button>
        <button type="button" data-command="outdent" title="Kurangi indentasi">←</button>
        <button type="button" data-command="indent" title="Tambah indentasi">→</button>
        <span class="rich-text-divider"></span>
        <button type="button" data-command="createLink" title="Sisipkan tautan">Tautan</button>
        <button type="button" data-command="unlink" title="Hapus tautan">Lepas tautan</button>
        <button type="button" data-command="removeFormat" title="Hapus format">Hapus format</button>
        <button type="button" data-command="undo" title="Urungkan">↶</button>
        <button type="button" data-command="redo" title="Ulangi">↷</button>
        <button type="button" data-insert-image title="Sisipkan gambar">＋ Gambar</button>
        <input type="file" accept="image/png,image/jpeg,image/webp" data-image-input hidden>
    </div>
    <div id="{{ $editorId }}" class="rich-text-content" contenteditable="true" role="textbox" aria-label="Isi konten" aria-multiline="true" data-placeholder="Mulai tulis konten di sini...">
        {!! $value !!}
    </div>
    <textarea name="{{ $name }}" data-rich-text-input hidden>{{ $value }}</textarea>
    <p class="rich-text-help">Tips: gunakan Ctrl+B untuk tebal, Ctrl+I untuk miring, dan Ctrl+K untuk tautan. Format akan tersimpan saat formulir dikirim.</p>
</div>

@once
    <style>
        .rich-text-editor{border:1px solid #dbe2ea;border-radius:12px;overflow:hidden;background:#fff;min-width:0}
        .rich-text-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:6px;padding:10px;border-bottom:1px solid #e8edf3;background:#f8fafc}
        .rich-text-toolbar button,.rich-text-toolbar select{min-height:34px;padding:6px 9px;border:1px solid #d8e0e9;border-radius:7px;background:#fff;color:#334155;font:inherit;font-size:12px;cursor:pointer}
        .rich-text-toolbar button:hover,.rich-text-toolbar button:focus-visible,.rich-text-toolbar select:focus-visible{border-color:#3985d6;background:#eff6ff;outline:0}
        .rich-text-toolbar button:active{background:#dbeafe}
        .rich-text-divider{width:1px;height:24px;background:#dbe2ea;margin:0 2px}
        .rich-text-content{min-height:260px;padding:16px;outline:none;line-height:1.75;color:#263445;overflow-wrap:anywhere;text-align:left}
        .rich-text-content:empty:before{content:attr(data-placeholder);color:#94a3b8;pointer-events:none}
        .rich-text-content:focus{box-shadow:inset 0 0 0 2px #bfdbfe}
        .rich-text-content h2,.rich-text-content h3,.rich-text-content h4{line-height:1.35;margin:1em 0 .5em}
        .rich-text-content ul,.rich-text-content ol{padding-left:1.6rem;margin:.65em 0}
        .rich-text-content blockquote{margin:1em 0;padding:.6em 1em;border-left:3px solid #60a5fa;background:#f8fafc;color:#475569}
        .rich-text-content img{display:block;width:auto;max-width:100%;max-height:480px;height:auto;object-fit:contain;margin:14px auto;border-radius:8px}
        .rich-text-content a{color:#2563eb;text-decoration:underline}
        .rich-text-help{margin:0;padding:8px 12px;border-top:1px solid #eef2f7;color:#64748b;font-size:11px;line-height:1.5}
        @media(max-width:600px){.rich-text-content{min-height:220px;padding:12px}.rich-text-toolbar{gap:5px;padding:8px}.rich-text-toolbar button,.rich-text-toolbar select{min-height:36px}}
    </style>
    <script src="{{ asset('js/rich-text-editor.js') }}?v=2"></script>
@endonce