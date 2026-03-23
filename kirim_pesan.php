<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

$stmt = $pdo->query("SELECT id, nama FROM produk ORDER BY nama");
$produk_list = $stmt->fetchAll();

$stmt = $pdo->query("SELECT id, account_name FROM onesender_config ORDER BY account_name");
$wa_accounts = $stmt->fetchAll();

$produk_json = json_encode(array_map(fn($p) => ['id' => (int)$p['id'], 'text' => $p['nama']], $produk_list));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>📤 CRM - Kirim Pesan Segmentasi</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    :root {
	  --champ:   #fff9c4;  /* kuning lembut */
	  --loyal:   #bbdefb;  /* biru muda */
	  --prime:   #ffecb3;  /* emas / premium */
	  --new:     #c8e6c9;  /* hijau muda */
	  --risk:    #f8bbd0;  /* pink warning */
	  --cold:    #d7ccc8;  /* abu-abu dingin */
	  --whale:   #e1bee7;  /* ungu lembut */
	  --others:  #eeeeee;  /* netral */
      --primary: #4361ee;
      --success: #06d6a0;
      --warning: #ffd166;
      --danger: #ef476f;
      --light: #f8f9fa;
      --dark: #212529;
      --card-bg: #ffffff;
      --border: #e0e0e0;
      --shadow: 0 4px 12px rgba(0,0,0,0.06);
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Segoe UI', system-ui, sans-serif;
      background: linear-gradient(135deg, #f5f7fa 0%, #e4edf5 100%);
      color: var(--dark);
      padding: 16px;
      line-height: 1.5;
    }

    .container { max-width: 1200px; margin: 0 auto; }

    header {
      text-align: center;
      padding: 20px 0 24px;
    }

    h1 {
      font-weight: 800;
      font-size: 28px;
      color: var(--primary);
      margin-bottom: 6px;
    }

    .subtitle { color: #6c757d; font-size: 16px; }

    .card {
      background: var(--card-bg);
      border-radius: 16px;
      padding: 20px;
      margin-bottom: 20px;
      box-shadow: var(--shadow);
      border: 1px solid var(--border);
      transition: transform 0.2s ease;
    }

    .card:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0,0,0,0.08); }

    .card-title {
      font-size: 18px;
      font-weight: 700;
      margin-bottom: 16px;
      color: var(--primary);
      display: flex;
      align-items: center;
      gap: 8px;
    }

    label {
      display: block;
      margin: 12px 0 6px;
      font-weight: 600;
      font-size: 14px;
      color: #495057;
    }

    input[type="text"],
    input[type="url"],
    input[type="date"],
    input[type="number"],
    select,
    textarea {
      width: 100%;
      padding: 12px;
      border: 1px solid var(--border);
      border-radius: 10px;
      font-size: 15px;
      transition: border-color 0.2s;
    }

    input:focus,
    select:focus,
    textarea:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.15);
    }

    textarea { min-height: 120px; resize: vertical; }

    /* Segmentasi */
    .segment-checkboxes {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-top: 8px;
    }

    .segment-item {
      padding: 8px 18px;
      border-radius: 50px;
      color: #212529;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      user-select: none;
      transition: all 0.2s;
      border: 2px solid transparent;
    }

    .segment-item:hover { transform: scale(1.03); }
    .segment-item.active { border-color: #4361ee; box-shadow: 0 2px 6px rgba(67, 97, 238, 0.2); }

    .segment-item.champ { background-color: var(--champ); }
	.segment-item.loyal { background-color: var(--loyal); }
	.segment-item.prime { background-color: var(--prime); }
	.segment-item.new { background-color: var(--new); }
	.segment-item.risk { background-color: var(--risk); }
	.segment-item.cold { background-color: var(--cold); }
	.segment-item.whale { background-color: var(--whale); }
	.segment-item.others { background-color: var(--others); }
	  
	.segment-item {
	  padding: 8px 18px;
	  border-radius: 50px;
	  color: #212529;
	  font-size: 13px;
	  font-weight: 600;
	  cursor: pointer;
	  user-select: none;
	  transition: all 0.2s;
	  border: 2px solid transparent;
	  position: relative; /* penting buat tooltip */
	}

	.segment-item[data-tooltip]::after {
	  content: attr(data-tooltip);
	  position: absolute;
	  left: 50%;
	  bottom: 130%;
	  transform: translateX(-50%);
	  background: rgba(33, 37, 41, 0.95);
	  color: #fff;
	  padding: 6px 10px;
	  border-radius: 6px;
	  font-size: 11px;
	  white-space: nowrap;
	  opacity: 0;
	  pointer-events: none;
	  transition: opacity 0.15s ease, transform 0.15s ease;
	  z-index: 20;
	}

	.segment-item[data-tooltip]::before {
	  content: '';
	  position: absolute;
	  left: 50%;
	  bottom: 120%;
	  transform: translateX(-50%);
	  border-width: 5px;
	  border-style: solid;
	  border-color: rgba(33, 37, 41, 0.95) transparent transparent transparent;
	  opacity: 0;
	  transition: opacity 0.15s ease;
	  z-index: 20;
	}

	.segment-item[data-tooltip]:hover::after,
	.segment-item[data-tooltip]:hover::before {
	  opacity: 1;
	}	

    /* Multi-select */
    .multi-select-container { position: relative; width: 100%; }
    .multi-select-input {
      width: 100%;
      padding: 12px 12px 12px 40px;
      border: 1px solid var(--border);
      border-radius: 10px;
      font-size: 15px;
      background: white;
    }
    .multi-select-input::before {
      content: "🔍";
      position: absolute;
      left: 14px;
      top: 50%;
      transform: translateY(-50%);
      color: #6c757d;
    }

    .multi-select-tags {
      margin-top: 12px;
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }

    .tag {
      background: var(--primary);
      color: white;
      padding: 6px 12px;
      border-radius: 20px;
      font-size: 13px;
      display: flex;
      align-items: center;
      gap: 6px;
      box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .tag-remove { cursor: pointer; font-weight: bold; }

    .dropdown-list {
      position: absolute;
      top: 100%;
      left: 0;
      right: 0;
      background: white;
      border: 1px solid var(--border);
      border-top: none;
      border-radius: 0 0 10px 10px;
      max-height: 200px;
      overflow-y: auto;
      z-index: 10;
      display: none;
      box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .dropdown-item {
      padding: 10px 16px;
      cursor: pointer;
      font-size: 14px;
    }

    .dropdown-item:hover { background: #f1f2f6; }
    .dropdown-item.selected { background: #e3e8f0; }

    /* Tabel Preview */
    .preview-container {
      max-height: 320px;
      overflow-y: auto;
      border: 1px solid var(--border);
      border-radius: 12px;
    }

    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 12px 10px; text-align: left; font-size: 13px; }
    th {
      background: #f8f9fa;
      font-weight: 700;
      color: #495057;
      position: sticky;
      top: 0;
      z-index: 2;
    }
    tr:nth-child(even) { background-color: #fcfdfe; }
    tr:hover { background-color: #edf2ff !important; }

    /* Tombol */
    .btn {
      background: var(--primary);
      color: white;
      border: none;
      padding: 14px;
      border-radius: 12px;
      cursor: pointer;
      width: 100%;
      font-weight: 700;
      font-size: 16px;
      margin-top: 10px;
      transition: background 0.2s;
      box-shadow: 0 4px 8px rgba(67, 97, 238, 0.3);
    }

    .btn:hover { background: #3a56e4; transform: translateY(-2px); }

    /* Batch input */
    .batch-inputs { display: flex; gap: 12px; flex-wrap: wrap; }
    .batch-inputs > div { flex: 1; min-width: 120px; }

    /* Radio & Checkbox */
    .radio-group { display: flex; gap: 20px; margin: 12px 0; }
    .radio-option { display: flex; align-items: center; gap: 6px; font-weight: 600; cursor: pointer; }
    .tgl-checkbox-label { display: flex; align-items: center; gap: 8px; font-weight: 600; }
  </style>
</head>
<body>
  <div class="container">
    <header>
      <h1><i class="fas fa-paper-plane"></i> Kirim Pesan Segmentasi</h1>
      <p class="subtitle">Berdasarkan RFM, produk, dan riwayat transaksi</p>
    </header>

    <form method="POST" action="proses_kirim.php">
      <div class="card">
        <h2 class="card-title"><i class="fas fa-edit"></i> Konten Pesan</h2>
        <div class="radio-group">
          <label class="radio-option">
            <input type="radio" name="tipe_pesan" value="text" checked>
            <i class="fas fa-comment"></i> Teks
          </label>
          <label class="radio-option">
            <input type="radio" name="tipe_pesan" value="image">
            <i class="fas fa-image"></i> Gambar
          </label>
        </div>

        <div id="pesanTeks">
          <textarea name="pesan" placeholder="Hai [nama], terima kasih sudah berlangganan! 💙" required></textarea>
        </div>

        <div id="pesanGambar" style="display:none; margin-top:16px;">
          <input type="text" name="link_gambar" placeholder="https://example.com/gambar-promo.jpg">
          <textarea name="caption" placeholder="Hai [nama], ini hadiah spesial buat kamu! 🎁"></textarea>
        </div>
      </div>

      <div class="card">
		  <h2 class="card-title"><i class="fas fa-users"></i> Segmentasi RFM</h2>
		  <div class="segment-checkboxes" id="segmentContainer">
			<?php 
			// Daftar segmen + tooltip singkat
			$segments = [
			  'Champ'  => 'Sering beli, nilai tinggi, masih aktif.',
			  'Prime'  => 'Baru beli tapi langsung spend lumayan.',				
			  'Loyal'  => 'Sudah repeat 2x, masih lumayan baru.',
			  'Whale'  => 'Total belanja sangat besar.',
			  'Risk'   => 'Dulu sering beli, sekarang mulai jarang.',
			  'New'    => 'Baru sekali beli, nilai kecil.',
			  'Cold'   => 'Sekali beli, sudah lama, kecil nilainya.',
			  'Others' => 'Di luar pola utama, segmentasi umum.'
			];

			foreach (array_keys($segments) as $seg):
				$class = strtolower($seg); // champ, loyal, prime, new, risk, cold, whale, others
				$tooltip = $segments[$seg];
			?>
			  <div 
				class="segment-item <?= $class ?>" 
				data-seg="<?= htmlspecialchars($seg) ?>"
				data-tooltip="<?= htmlspecialchars($tooltip) ?>"
			  >
				<?= htmlspecialchars($seg) ?>
			  </div>
			<?php endforeach; ?>
		  </div>
		  <input type="hidden" name="segments" id="segmentsInput">
		</div>

      <div class="card">
        <h2 class="card-title"><i class="fas fa-box"></i> Include Produk</h2>
        <p style="font-size:13px; color:#6c757d; margin-bottom:10px;">Kirim hanya ke yang pernah beli produk berikut:</p>
        <div class="multi-select-container" id="includeContainer">
          <input type="text" class="multi-select-input" placeholder="Cari produk...">
          <div class="dropdown-list"></div>
          <div class="multi-select-tags" id="includeTags"></div>
        </div>
        <input type="hidden" name="include_produk_json" id="includeProdukJson">
      </div>

      <div class="card">
        <h2 class="card-title"><i class="fas fa-ban"></i> Exclude Produk</h2>
        <p style="font-size:13px; color:#6c757d; margin-bottom:10px;">Jangan kirim ke yang pernah beli produk berikut:</p>
        <div class="multi-select-container" id="excludeContainer">
          <input type="text" class="multi-select-input" placeholder="Cari produk...">
          <div class="dropdown-list"></div>
          <div class="multi-select-tags" id="excludeTags"></div>
        </div>
        <input type="hidden" name="exclude_produk_json" id="excludeProdukJson">
      </div>

      <div class="card">
        <h2 class="card-title"><i class="fas fa-calendar-alt"></i> Filter Tanggal</h2>
        <label class="tgl-checkbox-label">
          <input type="checkbox" id="tglCheckbox">
          Gunakan rentang tanggal transaksi
        </label>
        <div id="tanggalFields" style="display:none; margin-top:16px;">
          <input type="date" name="tanggal_mulai" value="<?= date('Y-m-01') ?>">
          <input type="date" name="tanggal_akhir" value="<?= date('Y-m-d') ?>" style="margin-top:12px;">
        </div>
      </div>

      <div class="card">
        <h2 class="card-title"><i class="fas fa-list-ol"></i> Kirim Per Batch</h2>
        <p style="font-size:13px; color:#6c757d; margin-bottom:10px;">
          Batasi pengiriman hanya ke rentang nomor urut tertentu.
        </p>
        <div class="batch-inputs">
          <div>
            <label for="urut_awal">Dari No. Urut</label>
            <input type="number" id="urut_awal" name="urut_awal" min="1" value="1">
          </div>
          <div>
            <label for="urut_akhir">Sampai No. Urut</label>
            <input type="number" id="urut_akhir" name="urut_akhir" min="1" value="100">
          </div>
        </div>
      </div>

      <div class="card">
        <h2 class="card-title"><i class="fab fa-whatsapp"></i> Akun WhatsApp</h2>
        <select name="wa_account_id" required>
          <option value="">-- Pilih Akun Gateway --</option>
          <?php foreach($wa_accounts as $acc): ?>
            <option value="<?= (int)$acc['id'] ?>"><?= htmlspecialchars($acc['account_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <button type="submit" class="btn">
        <i class="fas fa-paper-plane"></i> Kirim Sekarang
      </button>
    </form>

    <!-- Tombol Update Segmentasi -->
    <div class="card">
      <h2 class="card-title"><i class="fas fa-sync-alt"></i> Update Segmentasi</h2>
      <p style="font-size:14px; color:#6c757d; margin-bottom:12px;">
        Klik tombol di bawah untuk memperbarui segmentasi berdasarkan data transaksi terbaru.
      </p>
      <button type="button" id="btnUpdateSegment" class="btn" style="background:#06d6a0;">
        <i class="fas fa-sync-alt"></i> Update Segmentasi Sekarang
      </button>
    </div>

    <!-- Preview -->
    <div class="card">
      <h2 class="card-title"><i class="fas fa-eye"></i> Preview Penerima 
        <small style="color:#6c757d; font-weight:normal;">
          (Menampilkan <span id="totalBatch">0</span> dari <span id="totalSemua">0</span> penerima)
        </small>
      </h2>
      <div class="preview-container">
        <table>
          <thead>
            <tr>
              <th>No.</th>
              <th>Nama & No WA</th>
              <th>Pembelian Terakhir</th>
              <th>Recency</th>
              <th>Frekuensi</th>
              <th>Monetary</th>
              <th>RFM</th>
              <th>Segment</th>
            </tr>
          </thead>
          <tbody id="previewTbody">
            <tr><td colspan="8" style="padding:20px; text-align:center; color:#6c757d;">Pilih filter untuk melihat preview...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <script>
    const produkList = <?= $produk_json ?>;

    // Toggle pesan teks/gambar
    document.querySelectorAll('input[name="tipe_pesan"]').forEach(radio => {
      radio.addEventListener('change', function() {
        if (this.value === 'text') {
          document.getElementById('pesanTeks').style.display = 'block';
          document.getElementById('pesanGambar').style.display = 'none';
        } else {
          document.getElementById('pesanTeks').style.display = 'none';
          document.getElementById('pesanGambar').style.display = 'block';
        }
      });
    });

    // Segmentasi
    let selectedSegments = [];
    document.querySelectorAll('.segment-item').forEach(el => {
      el.addEventListener('click', () => {
        el.classList.toggle('active');
        const seg = el.dataset.seg;
        if (el.classList.contains('active')) {
          if (!selectedSegments.includes(seg)) selectedSegments.push(seg);
        } else {
          selectedSegments = selectedSegments.filter(s => s !== seg);
        }
        document.getElementById('segmentsInput').value = selectedSegments.join(',');
        triggerPreview();
      });
    });

    // Tanggal
    document.getElementById('tglCheckbox').addEventListener('change', function() {
      document.getElementById('tanggalFields').style.display = this.checked ? 'block' : 'none';
      triggerPreview();
    });

    // Multi-select
    function initMultiSelect(containerId, tagsId, hiddenInputId) {
      const container = document.getElementById(containerId);
      const input = container.querySelector('.multi-select-input');
      const dropdown = container.querySelector('.dropdown-list');
      const tagsContainer = document.getElementById(tagsId);
      const hiddenInput = document.getElementById(hiddenInputId);
      let selected = [];

      input.addEventListener('click', () => showDropdown());
      input.addEventListener('input', () => showDropdown());

      function showDropdown() {
        const term = input.value.toLowerCase();
        dropdown.innerHTML = '';
        const filtered = produkList.filter(p => p.text.toLowerCase().includes(term));
        filtered.forEach(p => {
          const item = document.createElement('div');
          item.className = 'dropdown-item';
          if (selected.some(s => s.id === p.id)) item.classList.add('selected');
          item.textContent = p.text;
          item.addEventListener('click', () => {
            if (!selected.some(s => s.id === p.id)) {
              selected.push(p);
              renderTags();
            }
            input.value = '';
            hideDropdown();
            triggerPreview();
          });
          dropdown.appendChild(item);
        });
        dropdown.style.display = filtered.length ? 'block' : 'none';
      }

      function hideDropdown() {
        dropdown.style.display = 'none';
      }

      function renderTags() {
        tagsContainer.innerHTML = '';
        selected.forEach(p => {
          const tag = document.createElement('div');
          tag.className = 'tag';
          tag.innerHTML = `${p.text} <span class="tag-remove" data-id="${p.id}">×</span>`;
          tag.querySelector('.tag-remove').addEventListener('click', (e) => {
            e.stopPropagation();
            selected = selected.filter(s => s.id !== p.id);
            renderTags();
            triggerPreview();
          });
          tagsContainer.appendChild(tag);
        });
        hiddenInput.value = JSON.stringify(selected.map(p => p.id));
      }

      document.addEventListener('click', (e) => {
        if (!container.contains(e.target)) hideDropdown();
      });
    }

    initMultiSelect('includeContainer', 'includeTags', 'includeProdukJson');
    initMultiSelect('excludeContainer', 'excludeTags', 'excludeProdukJson');

    // === BATCH & PREVIEW ===
    let previewTimeout;
    function triggerPreview() {
      clearTimeout(previewTimeout);
      previewTimeout = setTimeout(fetchPreview, 500);
    }

    function fetchPreview() {
      const urutAwal = parseInt(document.getElementById('urut_awal').value) || 1;
      const urutAkhir = parseInt(document.getElementById('urut_akhir').value) || 100;

      const formData = {
        segments: selectedSegments,
        include_produk: JSON.parse(document.getElementById('includeProdukJson').value || '[]'),
        exclude_produk: JSON.parse(document.getElementById('excludeProdukJson').value || '[]'),
        tanggal_mulai: document.getElementById('tglCheckbox').checked 
          ? document.querySelector('input[name="tanggal_mulai"]').value 
          : null,
        tanggal_akhir: document.getElementById('tglCheckbox').checked 
          ? document.querySelector('input[name="tanggal_akhir"]').value 
          : null,
        urut_awal: urutAwal,
        urut_akhir: urutAkhir
      };

      if (selectedSegments.length === 0 && formData.include_produk.length === 0) {
        clearPreview("Pilih minimal 1 segment atau 1 produk include.");
        return;
      }

      fetch('backend/get_penerima.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(formData)
      })
      .then(r => r.json())
      .then(data => {
        document.getElementById('totalSemua').textContent = data.total || '0';
        document.getElementById('totalBatch').textContent = data.total_batch || '0';
        
        const tbody = document.getElementById('previewTbody');
        if (data.success && data.total_batch > 0) {
          let rows = '';
          data.penerima.forEach((p, index) => {
			  const noUrut = index + 1;
			  const segName = p.segment || 'Others';        // e.g. 'Champ'
			  const segmentClass = segName.toLowerCase();   // 'champ'

			  rows += `
				<tr style="background:var(--${segmentClass});">
				  <td>${noUrut}</td>
				  <td><strong>${p.nama}</strong><br><small>${p.nomor_wa}</small></td>
				  <td>${p.pembelian_terakhir}</td>
				  <td>${p.recency_hari} hari</td>
				  <td>${p.frekuensi}x</td>
				  <td>Rp ${p.monetary.toLocaleString('id-ID')}</td>
				  <td>${p.skor_rfm}</td>
				  <td><strong>${p.segment}</strong></td>
				</tr>
			  `;
			});
          tbody.innerHTML = rows;
        } else {
          tbody.innerHTML = `<tr><td colspan="8" style="padding:20px; text-align:center; color:var(--danger);">${data.error || 'Tidak ada data yang sesuai.'}</td></tr>`;
        }
      })
      .catch(err => {
        console.error('Preview error:', err);
        document.getElementById('previewTbody').innerHTML = `<tr><td colspan="8" style="padding:20px; text-align:center; color:var(--danger);">Gagal memuat preview.</td></tr>`;
      });
    }

    function clearPreview(msg) {
      document.getElementById('totalSemua').textContent = '0';
      document.getElementById('totalBatch').textContent = '0';
      document.getElementById('previewTbody').innerHTML = `<tr><td colspan="8" style="padding:20px; text-align:center; color:#6c757d;">${msg}</td></tr>`;
    }

    // === UPDATE SEGMENTASI ===
    document.getElementById('btnUpdateSegment').addEventListener('click', async () => {
      const btn = document.getElementById('btnUpdateSegment');
      const originalHTML = btn.innerHTML;
      btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';
      btn.disabled = true;

      try {
        const res = await fetch('backend/update_segmentasi.php');
        const data = await res.json();
        if (data.success) {
          alert(`✅ ${data.message}\n${data.updated} pelanggan diperbarui.`);
          triggerPreview();
        } else {
          alert('❌ ' + (data.error || 'Terjadi kesalahan.'));
        }
      } catch (e) {
        alert('❌ Gagal terhubung ke server.');
      } finally {
        btn.innerHTML = originalHTML;
        btn.disabled = false;
      }
    });

    // Trigger awal
    triggerPreview();
  </script>
</body>
</html>