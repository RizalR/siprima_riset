<?php
declare(strict_types=1);
namespace Siprima\Api;

require_once __DIR__.'/Catalog.php';
require_once __DIR__.'/Uploads.php';
require_once __DIR__.'/../../public/functions/formulir_f101.php';
require_once __DIR__.'/../../public/functions/formulir_f201.php';
require_once __DIR__.'/../../public/functions/formulir_f201_kematian.php';

/**
 * Formulir digital untuk aplikasi (F-1.01 KK, F-2.01 kelahiran dan kematian): validasi tanda tangan,
 * gambar halaman, dan pratinjau. Seluruh validasi dan gambar memakai fungsi website (formulir_render.php,
 * formulir_f101.php, formulir_f201*.php), sehingga formulir dari aplikasi identik dengan yang disusun website.
 */
final class Forms
{
    /** Kode formulir => layanan katalog. */
    private const SERVICES = ['f101'=>'kk','f201_kelahiran'=>'kelahiran','f201_kematian'=>'kematian'];

    // Tipe dokumen formulir lama (unggahan manual maupun hasil sistem dari pintu mana pun) yang diganti
    // halaman baru saat perbaikan ditandatangani ulang, seperti normalizeAktaDocType() di edit website.
    private const REPLACED = ['f101'=>['formulir_f101'],
        'f201_kelahiran'=>['formulir','formulir_kelahiran','formulir_f201','formulir_f201_kelahiran'],
        'f201_kematian'=>['formulir_f201','formulir_kematian']];

    public function __construct(private \mysqli $db) {}

    public static function replaced(array $s): array
    { return self::REPLACED[$s['digital_form']['code']??'']??[]; }

    /**
     * Tanda tangan untuk layanan yang sudah di-resolve: PNG bila layanan memakai formulir digital,
     * null bila tidak. `digital_form` untuk layanan lain ditolak seperti kunci tak dikenal lainnya.
     */
    public static function signature(array $s, array $input): ?string
    {
        if (empty($s['digital_form'])) {
            if (array_key_exists('digital_form',$input)) fail(422,'UNKNOWN_FIELDS','Isian tidak didukung.',['digital_form'=>'Layanan ini tidak memakai formulir digital.']);
            return null;
        }
        $form=$input['digital_form']??null;
        if (!is_array($form)) fail(422,'VALIDATION_ERROR','Tanda tangani formulir terlebih dahulu.',['digital_form'=>'Tanda tangan formulir diperlukan.']);
        only($form,['signature','agreed']);
        if (($form['agreed']??null)!==true) fail(422,'VALIDATION_ERROR','Centang pernyataan kebenaran data sebelum mengirim permohonan.',['digital_form.agreed'=>'Pernyataan wajib disetujui.']);
        $message=\siprima_formulir_validate_signature(is_string($form['signature']??null)?$form['signature']:'',$png);
        if ($message!=='') fail(422,'VALIDATION_ERROR',$message,['digital_form.signature'=>$message]);
        return $png;
    }

    /** Halaman formulir (JPEG) dari isian yang sudah divalidasi, dengan susunan data yang sama seperti website. */
    public static function render(array $s, array $fields, array $u, array $region, string $png, string $at): array
    {
        $code=$s['digital_form']['code'];
        $kecamatan=(string)$region['nama_kecamatan'];$desa=(string)$region['nama_desa'];
        try {
            return match ($code) {
                'f101'=>\siprima_f101_render(\siprima_f101_data_kartu_keluarga($fields,['jenis_permohonan'=>$fields['jenis_permohonan']??''],
                    (array)($fields['anggotaKeluarga']??[]),$u,$kecamatan,$desa,$at),$png),
                // $fields sudah memuat jenis/penolong/berat_bayi_gram/panjang_bayi_mm hasil Catalog::validate().
                'f201_kelahiran'=>[\siprima_f201_render(\siprima_f201_data_akta_kelahiran($fields,$fields,$u,$kecamatan,$desa,$at),$png)],
                'f201_kematian'=>[\siprima_f201_kematian_render(\siprima_f201_kematian_data($fields,$u,$kecamatan,$desa,$at),$png)],
            };
        } catch (\Throwable $e) {
            error_log('Formulir '.$code.' mobile render error: '.$e->getMessage());
            fail(422,'FORM_RENDER_FAILED','Formulir belum dapat dibuat. Silakan ulangi tanda tangan Anda lalu coba lagi.');
        }
    }

    /**
     * Menulis halaman ke folder unggahan mobile dan mengembalikan entri dokumen bertanda `generated`.
     * Path yang sudah ditulis dicatat di $written agar pemanggil dapat menghapusnya bila transaksi gagal.
     */
    public static function store(array $s, array $pages, string $at, array &$written): array
    {
        $form=$s['digital_form'];
        Uploads::directory(Uploads::root());
        $docs=[];$total=count($pages);
        foreach ($pages as $i=>$jpeg) {
            $name='formulir_'.$form['code'].'_h'.($i+1).'_'.time().'_'.bin2hex(random_bytes(8)).'.jpg';
            $path=Uploads::root().'/'.$name;
            if (file_put_contents($path,$jpeg,LOCK_EX)!==strlen($jpeg)) throw new \RuntimeException('Form page write failed');
            $written[]=$path;
            $docs[]=['path'=>'uploads/mobile/'.$name,'type'=>$form['doc_type'],'original_name'=>$form['title'].' — Halaman '.($i+1).' dari '.$total.' (dibuat sistem)',
                'uploaded_name'=>$name,'size'=>strlen($jpeg),'uploaded_at'=>$at,'generated'=>true];
        }
        return $docs;
    }

    /** Menghapus halaman yang sudah ditulis ketika penyimpanan permohonan dibatalkan. */
    public static function discard(array $written): void
    { foreach ($written as $path) if (is_file($path)) @unlink($path); }

    /**
     * Pratinjau halaman pertama tanpa menulis ke disk maupun database, seperti pratinjau_formulir*.php.
     * Isian divalidasi persis seperti pengajuan, termasuk kategori dan wilayah penugasan petugas desa.
     */
    public function preview(array $u, string $code, array $input): array
    {
        $service=self::SERVICES[$code]??fail(404,'NOT_FOUND','Formulir tidak ditemukan.');
        $base=Catalog::get($service,$u['role']);
        only($input,['fields','digital_form']);
        if (!is_array($input['fields']??null)) fail(422,'VALIDATION_ERROR','fields diperlukan.');
        // F-1.01 hanya untuk KK Baru; F-2.01 kelahiran mengikuti kategori yang dikirim.
        $s=Catalog::resolve($base,$code==='f101'?\KK_KATEGORI_DEFAULT:Catalog::categoryOf($base,$input['fields']));
        if (($s['digital_form']['code']??null)!==$code) fail(404,'NOT_FOUND','Pratinjau formulir belum tersedia.');
        Catalog::guard($this->db); // Jam layanan berlaku seperti pratinjau web (service_hours_guard_submission).
        // Rendering costs ~28 MB per page, so the website's own limits apply: one per 2 s, 60 per hour.
        rateLimit($this->db,'form-preview-burst',(string)$u['id'],1,2);
        rateLimit($this->db,'form-preview',(string)$u['id'],60,3600);
        $fields=Catalog::validate($code==='f101'?$input['fields']+[$s['category_field']=>\KK_KATEGORI_DEFAULT]:$input['fields'],$s);
        // Pratinjau hanya butuh tanda tangan; persetujuan pernyataan diminta saat mengirim.
        $form=is_array($input['digital_form']??null)?$input['digital_form']:[];
        $png=self::signature($s,['digital_form'=>['agreed'=>true]+$form]);
        $pages=self::render($s,$fields,$u,Catalog::region($this->db,$fields,$u),(string)$png,date('Y-m-d H:i:s'));
        return ['image'=>'data:image/jpeg;base64,'.base64_encode($pages[0]),'pages'=>count($pages)];
    }
}
