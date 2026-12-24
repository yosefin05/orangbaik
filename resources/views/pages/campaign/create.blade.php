<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Campaign Baru - OrangBaik.id</title>

    @include('components.pwa-head')
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ filemtime(public_path('css/global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/campaign-create.css') }}">

</head>

<body>

    <x-flash />

    @include('components.header')
    <main class="campaign-create-page">
        <section class="campaign-create-section">
            <div class="container">
                <x-alert-error />
                <form action="{{ route('campaign.store') }}" method="POST" enctype="multipart/form-data"
                    class="campaign-create-layout" id="campaignCreateForm" novalidate>
                    @csrf
                    {{-- LEFT FORM --}}
                    <div class="campaign-create-main">
                        @if(auth()->user()->isAdmin())
                            <section class="campaign-create-card">
                                <div class="campaign-create-card-head">
                                    <h2>Penggalang Dana Campaign</h2>
                                    <p>Pilih akun penggalang yang sudah disetujui sebagai pemilik campaign.</p>
                                </div>
                                <div class="campaign-field">
                                    <label for="penggalang_dana_id">Pemilik Campaign <span>*</span></label>
                                    <div class="campaign-select-wrap">
                                        <select id="penggalang_dana_id" name="penggalang_dana_id" required>
                                            <option value="">Pilih penggalang dana</option>
                                            @foreach(($penggalangs ?? collect()) as $penggalangOption)
                                                <option value="{{ $penggalangOption->id }}" @selected(old('penggalang_dana_id') == $penggalangOption->id)>{{ $penggalangOption->nama_penggalang }}</option>
                                            @endforeach
                                        </select>
                                        <i class="bi bi-chevron-down"></i>
                                    </div>
                                    @error('penggalang_dana_id')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>
                            </section>
                        @endif
                        <div class="campaign-create-heading">
                            <h1>Buat Campaign Baru</h1>
                            <p>Lengkapi informasi campaign Anda dengan jelas agar siap dipublikasikan.</p>
                        </div>
                        {{-- THUMBNAIL --}}
                        <section class="campaign-create-card">
                            <div class="campaign-create-card-head">
                                <h2>Thumbnail / Poster Campaign</h2>
                                <p>Unggah gambar landscape dengan rasio 16:9 (disarankan 1600 × 900 px) agar tampil utuh dan konsisten di seluruh halaman.</p>
                            </div>
                            <label class="campaign-upload-large" for="thumbnail">
                                <input type="file" id="thumbnail" name="thumbnail"
                                    accept="image/png,image/jpeg,image/jpg,image/webp" hidden required>
                                <img src="" alt="" class="campaign-upload-preview" data-preview="thumbnail" hidden>
                                <span class="campaign-upload-placeholder">
                                    <i class="bi bi-image"></i>
                                </span>
                                <span class="campaign-upload-button">
                                    <i class="bi bi-camera-fill"></i>
                                </span>
                            </label>
                            <small class="campaign-note">Catatan: Gunakan rasio 16:9 (contoh 1600 × 900 px). Gambar akan ditampilkan tanpa dipotong.</small>
                        </section>

                        {{-- INFO CAMPAIGN --}}
                        <section class="campaign-create-card">
                            <div class="campaign-create-card-head">
                                <h2>Informasi Campaign</h2>
                                <p>Lengkapi informasi campaign secara jelas agar mudah dipahami dan dipercaya calon
                                    donatur.</p>
                            </div>
                            <div class="campaign-field">
                                <label for="judul_campaign">Judul Campaign <span>*</span></label>
                                <div class="campaign-input-wrap">
                                    <input type="text" id="judul_campaign" name="judul"
                                        value="{{ old('judul') }}" placeholder="Masukkan judul campaign Anda"
                                        required>
                                    <i class="bi bi-pencil-fill"></i>
                                </div>
                            </div>

                            {{-- Custom Slug --}}
                            <div class="campaign-field">
                                <label for="custom_slug">Link Campaign <small>(Opsional)</small></label>
                                <div class="campaign-slug-wrap">
                                    <span class="slug-prefix">orangbaik.id/</span>
                                    <input type="text" name="custom_slug" id="custom_slug" class="slug-input"
                                        placeholder="contoh: bantu-korban-banjir" value="{{ old('custom_slug') }}"
                                        pattern="[a-z0-9]+(?:-[a-z0-9]+)*" maxlength="120"
                                        title="Gunakan huruf kecil, angka, dan tanda hubung tunggal di antara kata."
                                        spellcheck="false" inputmode="url">
                                </div>
                                <small class="campaign-note">Gunakan nama singkat agar mudah dibagikan.</small>
                            </div>

                            <div class="campaign-field">
                                <label for="deskripsi_campaign">Deskripsi Campaign <span>*</span></label>
                                <x-rich-text-editor name="deskripsi" id="deskripsi_campaign"
                                    :value="old('deskripsi')" />
                            </div>
                        </section>

                        {{-- DETAIL CAMPAIGN --}}
                        <section class="campaign-create-card">
                            <div class="campaign-create-card-head">
                                <h2>Detail Campaign</h2>
                                <p>Atur periode campaign dan target donasi sebagai acuan selama proses penggalangan dana
                                    berlangsung.</p>
                            </div>
                            <div class="campaign-two-grid">
                                <div class="campaign-field">
                                    <label for="tanggal_mulai">Tanggal Mulai <span>*</span></label>
                                    <div class="campaign-input-wrap">
                                        <input type="date" id="tanggal_mulai" name="tanggal_mulai"
                                            value="{{ old('tanggal_mulai', $today) }}" required>
                                        <i class="bi bi-calendar-event-fill"></i>
                                    </div>
                                </div>
                                <div class="campaign-field">
                                    <label for="tanggal_akhir">Tanggal Akhir <small>(Opsional, tanpa batas jika
                                            kosong)</small></label>
                                    <div class="campaign-input-wrap">
                                        <input type="date" id="tanggal_akhir" name="tanggal_berakhir"
                                            value="{{ old('tanggal_berakhir') }}">
                                        <i class="bi bi-calendar-event-fill"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="campaign-field">
                                <label for="target_donasi">Target Donasi <span>*</span></label>
                                <div class="campaign-money-wrap">
                                    <span>Rp</span>
                                    <input type="text" id="target_donasi" name="target_donasi"
                                        value="{{ old('target_donasi') }}" placeholder="0" inputmode="numeric"
                                        data-money required>
                                </div>
                            </div>
                            <div class="campaign-field">
                                <label for="minimal_donasi">Minimal Donasi <small>(Opsional)</small></label>
                                <div class="campaign-money-wrap">
                                    <span>Rp</span>
                                    <input type="text" id="minimal_donasi" name="minimal_donasi"
                                        value="{{ old('minimal_donasi', '5000') }}" placeholder="Minimal Rp 5.000"
                                        inputmode="numeric" data-money>
                                </div>
                                <small class="campaign-note">Minimal donasi default Rp 5.000 jika tidak diisi.</small>
                            </div>
                        </section>

                        {{-- CATEGORY --}}
                        <section class="campaign-create-card">
                            <div class="campaign-create-card-head">
                                <h2>Pilih Kategori untuk Campaign Anda</h2>
                                <p>
                                    Pilih kategori sesuai kebutuhan campaign agar informasi
                                    tersampaikan dengan lebih jelas kepada donatur.
                                </p>
                            </div>
                            {{-- Kategori --}}
                            <div class="campaign-field">
                                <label for="kategori_id">
                                    Kategori Campaign <span>*</span>
                                </label>
                                <div class="campaign-select-wrap">
                                    <select id="kategori_id" name="kategori_id" required>
                                        <option value="">
                                            Pilih kategori campaign Anda
                                        </option>
                                        @foreach ($kategori as $item)
                                            <option value="{{ $item->id }}" {{ old('kategori_id') == $item->id ? 'selected' : '' }}>
                                                {{ $item->nama_kategori }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <i class="bi bi-chevron-down"></i>
                                </div>
                                @error ('kategori_id')
                                    <small class="text-danger">
                                        {{ $message }}
                                    </small>
                                @enderror
                            </div>

                            {{-- TIPE CAMPAIGN --}}
                            <div class="campaign-field">
                                <label for="campaign_type">
                                    Tipe Campaign <span>*</span>
                                </label>
                                <div class="campaign-select-wrap">
                                    <select id="campaign_type" name="campaign_type" required>
                                        <option value="regular" {{ old('campaign_type') == 'regular' ? 'selected' : '' }}>
                                            Campaign Reguler
                                        </option>
                                        <option value="emergency" {{ old('campaign_type') == 'emergency' ? 'selected' : '' }}>
                                            🔥 Donasi Darurat (Perlu Persetujuan Admin)
                                        </option>
                                        <option value="sustainable" {{ old('campaign_type') == 'sustainable' ? 'selected' : '' }}>
                                            ♻️ Donasi Berkelanjutan (Perlu Persetujuan Admin)
                                        </option>
                                    </select>
                                    <i class="bi bi-chevron-down"></i>
                                </div>
                                @error ('campaign_type')
                                    <small class="text-danger">
                                        {{ $message }}
                                    </small>
                                @enderror
                                <small class="campaign-note" id="campaignTypeNote">
                                    <strong>Catatan:</strong> Campaign darurat dan berkelanjutan memerlukan
                                    persetujuan admin sebelum ditampilkan di halaman utama.
                                    Campaign reguler langsung tampil.
                                </small>
                            </div>

                            {{-- Filter --}}
                            <div class="campaign-field">
                                <label>
                                    Filter Campaign <span>*</span>
                                </label>
                                <div class="campaign-filter-grid">
                                    @foreach ($filter as $item)
                                        <label class="campaign-filter-item">
                                            <input type="checkbox" name="filter[]" value="{{ $item->id }}"
                                                @checked(in_array($item->id, old('filter', [])))>
                                            <span>
                                                {{ $item->nama_filter }}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                <small class="campaign-note" id="filterNote">
                                    Catatan: maksimal 4 filter.
                                </small>
                                @error ('filter')
                                    <small class="text-danger">
                                        {{ $message }}
                                    </small>
                                @enderror
                            </div>
                        </section>
                    </div>
                    {{-- RIGHT SIDEBAR --}}
                    <aside class="campaign-create-sidebar">
                        {{-- PACKAGE SECTION --}}
                        <section class="campaign-side-card">
                            <div class="campaign-side-head">
                                <h2>Package Donasi <small>(Opsional)</small></h2>
                                <p>Tambahkan package donasi agar donatur lebih mudah memilih. Jika tidak diisi, akan
                                    muncul pilihan nominal default.</p>
                            </div>
                            <div class="campaign-package-list" id="packageList">
                                <div class="campaign-package-item" data-package-item>
                                    <div class="campaign-package-title">
                                        <strong>Package 1</strong>
                                        <button type="button" data-remove-package>
                                            <i class="bi bi-trash-fill"></i>
                                        </button>
                                    </div>
                                    <label class="package-image-upload">
                                        <input type="file" name="packages[0][image]"
                                            accept="image/png,image/jpeg,image/jpg,image/webp" hidden>
                                        <span>
                                            <i class="bi bi-image"></i>
                                        </span>
                                        <small>Tambahkan Gambar</small>
                                    </label>
                                    <div class="campaign-field compact">
                                        <label>Judul Package <small>(Opsional)</small></label>
                                        <div class="campaign-input-wrap">
                                            <input type="text" name="packages[0][title]"
                                                placeholder="Masukkan judul package">
                                            <i class="bi bi-pencil-fill"></i>
                                        </div>
                                    </div>
                                    <div class="campaign-field compact">
                                        <label>Deskripsi Package <small>(Opsional)</small></label>
                                        <div class="campaign-input-wrap">
                                            <textarea name="packages[0][description]" rows="3"
                                                placeholder="Masukkan deskripsi package"></textarea>
                                            <i class="bi bi-pencil-fill"></i>
                                        </div>
                                    </div>
                                    <div class="campaign-field compact">
                                        <label>Nominal Package <small>(Opsional)</small></label>
                                        <div class="campaign-money-wrap">
                                            <span>Rp</span>
                                            <input type="text" name="packages[0][nominal]" placeholder="0"
                                                inputmode="numeric" data-money>
                                        </div>
                                        <div class="package-extra-feature"></div>
                                    </div>
                                </div>
                            </div>
                            <button type="button" class="campaign-add-package" id="addPackageButton">
                                <i class="bi bi-plus-lg"></i>
                                <span>Tambahkan Package Baru</span>
                            </button>
                            <small class="campaign-note">Jika tidak menambahkan package, akan muncul pilihan nominal
                                default (Rp 10.000, Rp 25.000, Rp 50.000, Rp 100.000).</small>
                        </section>

                        {{-- FITUR LAINNYA --}}
                        <section class="campaign-side-card">
                            <div class="campaign-side-head">
                                <h2>Tambahkan Fitur Lainnya <span>(Opsional)</span></h2>
                            </div>

                            <div class="campaign-feature-list">
                                <!-- Jumlah Package -->
                                <div class="feature-row">
                                    <label class="feature-check">
                                        <input type="checkbox" id="toggleQuantity" name="enable_quantity">
                                        <span></span>
                                    </label>
                                    <div class="feature-row-body">
                                        <strong>Jumlah Package</strong>
                                        <small>Donatur bisa memilih jumlah lebih dari satu</small>
                                    </div>
                                    <div class="feature-counter">
                                        <button type="button" class="minus">
                                            <i class="bi bi-dash"></i>
                                        </button>
                                        <span class="qty">1</span>
                                        <button type="button" class="plus">
                                            <i class="bi bi-plus"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- Nama Donatur -->
                                <div class="feature-input-card">
                                    <label class="feature-check">
                                        <input type="checkbox" id="toggleDonatur" name="enable_nama_donatur">
                                        <span></span>
                                    </label>
                                    <div class="feature-input">
                                        <input type="text" placeholder="Nama Donatur">
                                        <small>Donatur dapat mengisi nama pada formulir donasi</small>
                                        <i class="bi bi-pencil-fill"></i>
                                    </div>
                                </div>

                                <div class="feature-row">
                                    <label class="feature-check">
                                        <input type="checkbox" id="togglePekurban" name="enable_nama_pekurban" value="1">
                                        <span></span>
                                    </label>
                                    <div class="feature-row-body">
                                        <strong>Nama Pekurban</strong>
                                        <small>Donatur dapat mencantumkan satu nama untuk setiap package yang dipilih</small>
                                    </div>
                                </div>

                                <!-- Nominal -->
                                <div class="feature-input-card">
                                    <label class="feature-check">
                                        <input type="checkbox" id="toggleNominal" name="enable_custom_nominal">
                                        <span></span>
                                    </label>
                                    <div class="feature-money">
                                        <label>Nominal Lainnya</label>
                                        <div class="money-box">
                                            <span>Rp</span>
                                            <input type="text" placeholder="0" inputmode="numeric" data-money>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        {{-- PREVIEW --}}
                        <section class="campaign-side-card">
                            <div class="campaign-side-head">
                                <h2>Pratinjau Tata Letak Package</h2>
                                <p>Preview sederhana tampilan pilihan donasi.</p>
                            </div>
                            <div class="campaign-layout-preview">
                                <div id="previewPackageList"></div>
                            </div>
                        </section>

                        <button type="submit" name="action" value="draft" class="campaign-submit-button campaign-draft-button">
                            <i class="bi bi-file-earmark"></i>
                            <span>Simpan Draft</span>
                        </button>
                        <button type="submit" name="action" value="publish" class="campaign-submit-button" id="publishBtn">
                            <i class="bi bi-send-fill"></i>
                            <span>Publikasikan Campaign</span>
                        </button>
                    </aside>

                </form>
            </div>
        </section>
    </main>

    @include('components.footer')
    <script src="{{ asset('js/header.js') }}"></script>
    <script src="{{ asset('js/campaign-create.js') }}"></script>
    <script src="{{ asset('js/campaign-type.js') }}"></script>

</body>

</html>
