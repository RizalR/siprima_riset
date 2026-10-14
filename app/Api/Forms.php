<?php
declare(strict_types=1);
namespace Siprima\Api;

require_once __DIR__.'/Catalog.php';
require_once __DIR__.'/Uploads.php';
require_once __DIR__.'/../../public/functions/formulir_f101.php';

/**
 * Formulir digital F-1.01 untuk aplikasi: validasi tanda tangan, gambar halaman, dan pratinjau.
 * Seluruh validasi dan gambar memakai fungsi website (formulir_render.php, formulir_f101.php),
 * sehingga formulir dari aplikasi identik dengan yang disusun kk.php.
 */
final class Forms
{
    public function __construct(private \mysqli $db) {}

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

    /** Halaman F-1.01 (JPEG) dari isian yang sudah divalidasi, dengan susunan data yang sama seperti kk.php. */
    public static function render(array $fields, array $u, array $region, string $png, string $at): array
    {
        try {
            return \siprima_f101_render(\siprima_f101_data_kartu_keluarga($fields,['jenis_permohonan'=>$fields['jenis_permohonan']??''],
                (array)($fields['anggotaKeluarga']??[]),$u,(string)$region['nama_kecamatan'],(string)$region['nama_desa'],$at),$png);
        } catch (\Throwable $e) {
            error_log('Formulir F-1.01 mobile render error: '.$e->getMessage());
            fail(422,'FORM_RENDER_FAILED','Formulir belum dapat dibuat. Silakan ulangi tanda tangan Anda lalu coba lagi.');
        }
    }

    /**
     * Menulis halaman ke folder unggahan mobile dan mengembalikan entri dokumen bertanda `generated`.
     * Path yang sudah ditulis dicatat di $written agar pemanggil dapat menghapusnya bila transaksi gagal.
     */
    public static function store(array $pages, string $at, array &$written): array
    {
        Uploads::directory(Uploads::root());
        $docs=[];$total=count($pages);
        foreach ($pages as $i=>$jpeg) {
            $name='formulir_f101_h'.($i+1).'_'.time().'_'.bin2hex(random_bytes(8)).'.jpg';
            $path=Uploads::root().'/'.$name;
            if (file_put_contents($path,$jpeg,LOCK_EX)!==strlen($jpeg)) throw new \RuntimeException('Form page write failed');
            $written[]=$path;
            $docs[]=['path'=>'uploads/mobile/'.$name,'type'=>'formulir_f101','original_name'=>'Formulir F-1.01 Biodata Keluarga — Halaman '.($i+1).' dari '.$total.' (dibuat sistem)',
                'uploaded_name'=>$name,'size'=>strlen($jpeg),'uploaded_at'=>$at,'generated'=>true];
        }
        return $docs;
    }

    /** Menghapus halaman yang sudah ditulis ketika penyimpanan permohonan dibatalkan. */
    public static function discard(array $written): void
    { foreach ($written as $path) if (is_file($path)) @unlink($path); }

    /**
     * Pratinjau halaman pertama tanpa menulis ke disk maupun database, seperti pratinjau_formulir_kk.php.
     * Isian divalidasi persis seperti pengajuan KK Baru, termasuk wilayah penugasan petugas desa.
     */
    public function preview(array $u, string $code, array $input): array
    {
        if ($code!=='f101') fail(404,'NOT_FOUND','Formulir tidak ditemukan.');
        $s=Catalog::resolve(Catalog::get('kk',$u['role']),\KK_KATEGORI_DEFAULT);
        if (empty($s['digital_form'])) fail(404,'NOT_FOUND','Pratinjau formulir belum tersedia.');
        only($input,['fields','digital_form']);
        if (!is_array($input['fields']??null)) fail(422,'VALIDATION_ERROR','fields diperlukan.');
        Catalog::guard($this->db); // Jam layanan berlaku seperti pratinjau web (service_hours_guard_submission).
        // Rendering costs ~28 MB per page, so the website's own limits apply: one per 2 s, 60 per hour.
        rateLimit($this->db,'form-preview-burst',(string)$u['id'],1,2);
        rateLimit($this->db,'form-preview',(string)$u['id'],60,3600);
        $fields=Catalog::validate($input['fields']+[$s['category_field']=>\KK_KATEGORI_DEFAULT],$s);
        // Pratinjau hanya butuh tanda tangan; persetujuan pernyataan diminta saat mengirim.
        $form=is_array($input['digital_form']??null)?$input['digital_form']:[];
        $png=self::signature($s,['digital_form'=>['agreed'=>true]+$form]);
        $pages=self::render($fields,$u,Catalog::region($this->db,$fields,$u),(string)$png,date('Y-m-d H:i:s'));
        return ['image'=>'data:image/jpeg;base64,'.base64_encode($pages[0]),'pages'=>count($pages)];
    }
}
