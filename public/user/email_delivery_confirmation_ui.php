<?php
declare(strict_types=1);
require_once __DIR__ . '/../functions/email_delivery.php';

function email_delivery_confirmation_ui(mysqli $db, string $table, int $id, int $userId, string $knownStatus = '', string $knownStatusAt = ''): string
{
    try {
        $state = email_delivery_status($db, $table, $id, $userId);
    } catch (Throwable $e) {
        $state = ['available' => false];
    }
    if (empty($state['available']) && strtolower(trim($knownStatus)) === 'selesai' && $knownStatusAt !== '') {
        try {
            $eligibleTs = email_delivery_eligible_timestamp($knownStatusAt, $table);
            $state = ['available'=>true, 'eligible'=>time() >= $eligibleTs,
                'seconds_remaining'=>max(0, $eligibleTs - time()), 'status'=>'menunggu'];
        } catch (Throwable $e) {
            $state = ['available' => false];
        }
    }
    if (empty($state['available'])) {
        return '<div class="delivery-confirmation"><div class="delivery-actions"><button type="button" disabled>Sudah Masuk</button>'
            . '<button type="button" disabled>Belum Masuk</button></div><span class="delivery-muted">Aktif setelah status Selesai</span></div>';
    }
    if (empty($state['eligible'])) {
        $minutes = max(1, (int)ceil(((int)$state['seconds_remaining']) / 60));
        if (!empty($state['is_recheck'])) {
            return '<div class="delivery-confirmation"><div class="delivery-tte"><strong>⏳ Menunggu TTE</strong>'
                . '<span>Dokumen sedang menunggu TTE. Periksa email kembali dalam ' . $minutes . ' menit.</span></div>'
                . '<div class="delivery-actions"><button type="button" disabled>Sudah Masuk</button>'
                . '<button type="button" disabled>Belum Masuk</button></div></div>';
        }
        return '<div class="delivery-confirmation"><div class="delivery-actions"><button type="button" disabled>Sudah Masuk</button>'
            . '<button type="button" disabled>Belum Masuk</button></div><span class="delivery-muted">Aktif dalam ' . $minutes . ' menit</span></div>';
    }
    $status = (string)($state['status'] ?? 'menunggu');
    if ($status === 'menunggu') {
        $tableArg = htmlspecialchars(json_encode($table), ENT_QUOTES, 'UTF-8');
        return '<div class="delivery-actions"><button type="button" class="delivery-yes" onclick="confirmSpecialDelivery(' . $tableArg . ',' . $id . ',\'sudah_masuk\')">Sudah Masuk</button>'
            . '<button type="button" class="delivery-no" onclick="confirmSpecialDelivery(' . $tableArg . ',' . $id . ',\'belum_masuk\')">Belum Masuk</button></div>';
    }
    $labels = ['sudah_masuk'=>'Sudah diterima','belum_masuk'=>'Menunggu operator','perlu_pengajuan_baru'=>'Perlu pengajuan baru'];
    if ($status === 'sudah_masuk') {
        return '<span class="delivery-state" data-feedback-auto="1" data-feedback-table="'
            . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . '" data-feedback-id="' . $id . '">Sudah diterima</span>';
    }
    $label = htmlspecialchars($labels[$status] ?? ucfirst(str_replace('_', ' ', $status)), ENT_QUOTES, 'UTF-8');
    if (in_array($status, ['diunggah_operator', 'sebagian_diunggah_perlu_pengajuan_baru'], true)) {
        $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $isPartial = $status === 'sebagian_diunggah_perlu_pengajuan_baru';
        $files = is_array($state['files'] ?? null) ? $state['files'] : [];
        $html = '<div class="operator-documents' . ($isPartial ? ' operator-documents--partial' : '') . '">'
            . '<div class="operator-documents__title"><span aria-hidden="true">📄</span> '
            . ($isPartial ? 'Sebagian Dokumen Tersedia' : 'Dokumen dari Operator') . '</div><div class="operator-documents__list">';
        $count = 0;
        foreach ($files as $file) {
            $url = (string)($file['download_url'] ?? '');
            if ($url === '') continue;
            $count++;
            $bytes = (int)($file['file_size'] ?? 0);
            $meta = $bytes <= 0 ? 'PDF' : ($bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : number_format($bytes / 1024, 1) . ' KB');
            $ts = !empty($file['uploaded_at']) ? strtotime((string)$file['uploaded_at']) : false;
            if ($ts !== false) $meta .= ' • ' . date('d-m-Y H:i', $ts) . ' WITA';
            $html .= '<div class="operator-document"><div class="operator-document__info"><strong>'
                . $e($file['original_name'] ?? 'Dokumen hasil proses.pdf') . '</strong><span>' . $e($meta) . '</span></div>'
                . '<a class="operator-document__download" href="' . $e($url) . '" data-feedback-table="' . $e($table)
                . '" data-feedback-id="' . $id . '"><span aria-hidden="true">↓</span> Download</a></div>';
        }
        $html .= '</div>';
        if ($count === 0) {
            $html .= '<p class="operator-documents__note">Dokumen sedang disiapkan. Silakan muat ulang halaman beberapa saat lagi.</p>';
        }
        if ($isPartial) {
            $note = trim((string)($state['catatan_operator'] ?? ''));
            $html .= '<p class="operator-documents__note"><strong>Catatan operator:</strong> ' . ($note !== '' ? nl2br($e($note)) : '-') . '</p>';
        }
        return $html . '</div>';
    }
    if ($status === 'perlu_pengajuan_baru') {
        $note = trim((string)($state['catatan_operator'] ?? ''));
        $noteHtml = $note !== ''
            ? nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8'))
            : '-';
        return '<div class="delivery-state-detail"><span class="delivery-state">' . $label . '</span>'
            . '<span class="delivery-operator-note"><strong>Catatan operator:</strong> ' . $noteHtml . '</span></div>';
    }
    return '<span class="delivery-state">' . $label . '</span>';
}

function email_delivery_confirmation_assets(): void
{
    $csrf = json_encode(csrf_token());
    echo <<<HTML
<style>.delivery-confirmation{display:grid;gap:5px;min-width:155px}.delivery-actions{display:flex;gap:6px;flex-wrap:wrap}.delivery-actions button{border:0;border-radius:6px;padding:7px 9px;color:#fff;cursor:pointer}.delivery-actions button:disabled{background:#94a3b8;cursor:not-allowed;opacity:.8}.delivery-yes{background:#16a34a}.delivery-no{background:#dc2626}.delivery-muted{font-size:12px;color:#64748b}.delivery-tte{display:grid;gap:3px;padding:8px 10px;border:1px solid #a5f3fc;border-radius:8px;background:#ecfeff;color:#155e75;font-size:12px;line-height:1.45}.delivery-state{font-size:12px;font-weight:600;color:#0f766e}.delivery-state-detail{display:grid;gap:6px;min-width:180px}.delivery-operator-note{font-size:12px;line-height:1.45;color:#475569;white-space:normal;overflow-wrap:anywhere}
.operator-documents{min-width:230px;padding:12px;border:1px solid #86efac;border-radius:10px;background:#f0fdf4;color:#14532d}.operator-documents--partial{border-color:#fbbf24;background:#fffbeb;color:#78350f}.operator-documents__title{display:flex;align-items:center;gap:7px;margin-bottom:10px;font-size:13px;font-weight:800}.operator-documents__list{display:grid;gap:8px}.operator-document{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px;border:1px solid rgba(22,101,52,.16);border-radius:8px;background:#fff}.operator-document__info{min-width:0;display:grid;gap:3px}.operator-document__info strong{overflow-wrap:anywhere;color:#1e293b;font-size:12px}.operator-document__info span{color:#64748b;font-size:10px}.operator-document__download{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;gap:5px;min-height:38px;padding:0 11px;border-radius:7px;background:#15803d;color:#fff;font-size:11px;font-weight:800;text-decoration:none}.operator-documents__note{margin:8px 0 0;font-size:12px;line-height:1.5;white-space:normal;overflow-wrap:anywhere}
@media (max-width:768px){.operator-documents{min-width:0}.operator-document{flex-direction:column;align-items:stretch}.operator-document__download{min-height:44px}}</style>
<script>
window.CSRF_TOKEN=window.CSRF_TOKEN||{$csrf};
function confirmSpecialDelivery(sourceTable,id,confirmation){
  if(confirmation==='belum_masuk'){window.openEmailDeliveryNoteModal?.(id,sourceTable);return;}
  if(!confirm('Konfirmasi dokumen sudah masuk ke email?'))return;
  const body=new URLSearchParams({csrf_token:window.CSRF_TOKEN||'',source_table:sourceTable,permohonan_id:String(id),confirmation,catatan:''});
  const endpoint=new URL('../user/confirm_email_delivery.php',window.location.href).href;
  fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},credentials:'same-origin',body})
    .then(async r=>{const raw=await r.text();let data;try{data=JSON.parse(raw)}catch(e){throw new Error('Respons server tidak valid (HTTP '+r.status+').')}return{ok:r.ok,data}}).then(({ok,data})=>{if(!ok||!data.success)throw new Error(data.message||'Konfirmasi gagal.');
      const reload=()=>location.reload();window.requestPermohonanFeedback?window.requestPermohonanFeedback(sourceTable,id,'konfirmasi',reload):reload();
    }).catch(error=>alert(error.message||'Konfirmasi gagal.'));
}
</script>
HTML;
}
