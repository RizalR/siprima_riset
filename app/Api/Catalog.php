<?php
declare(strict_types=1);
namespace Siprima\Api;

require_once __DIR__.'/../config/service_hours.php';
require_once __DIR__.'/Uploads.php';
require_once __DIR__.'/../../public/functions/formulir_f101.php';
require_once __DIR__.'/../../public/functions/formulir_f201.php';
require_once __DIR__.'/../../public/functions/kk_kategori.php';
require_once __DIR__.'/../../public/functions/akta_kelahiran_kategori.php';
require_once __DIR__.'/../config/document_features.php';
require_once __DIR__.'/../config/layanan_aktif.php';

final class Catalog
{
    /** Kode layanan API => kunci layanan di Admin -> Aktivasi Layanan (app/config/layanan_aktif.php). */
    private const LAYANAN_AKTIF = ['kk'=>'kk','kelahiran'=>'akta_kelahiran','kematian'=>'akta_kematian','pindah'=>'pindah_alamat',
        'pindah_online'=>'pindah_online','peristiwa'=>'lapor_peristiwa'];

    // Formulir F-1.01 yang disusun server dari isian dan tanda tangan, seperti kk.php. Pernyataan sama dengan web.
    private const F101_FORM = ['code'=>'f101','doc_type'=>'formulir_f101','title'=>'Formulir F-1.01 Biodata Keluarga',
        'statement'=>'Demikian formulir ini saya isi dengan sesungguhnya. Apabila keterangan tersebut tidak sesuai dengan keadaan sebenarnya, saya bersedia dikenakan sanksi sesuai ketentuan peraturan perundang-undangan yang berlaku.',
        'preview'=>true];

    /** Sakelar Admin -> Manajemen Formulir Digital per pintu: petugas desa (ADD) terpisah dari pemohon umum. */
    public static function digitalForm(string $role): bool
    { return $role==='petugas_desa' ? \FORMULIR_F101_ADD_AUTO_ENABLED : \FORMULIR_F101_AUTO_ENABLED; }

    // Isian tambahan F-2.01 kelahiran, divalidasi siprima_f201_validate_fields seperti akta_kelahiran.php.
    // Berat dan panjang diterima dalam kg/cm ("3,2") dan disimpan sebagai berat_bayi_gram/panjang_bayi_mm.
    private const F201_BIRTH = ['jenis_kelahiran','penolong_kelahiran','berat_bayi','panjang_bayi'];

    /**
     * Formulir F-2.01 kelahiran/kematian untuk pintu ini, atau null bila sakelar admin pintu itu mati.
     * Tipe dokumen dan pernyataan sama dengan halaman website pintu tersebut.
     */
    private static function f201Form(string $jenis, bool $add): ?array
    {
        $on=$jenis==='kelahiran'
            ? ($add?\FORMULIR_F201_ADD_AUTO_ENABLED:\FORMULIR_F201_AUTO_ENABLED)
            : ($add?\FORMULIR_F201_KEMATIAN_ADD_AUTO_ENABLED:\FORMULIR_F201_KEMATIAN_AUTO_ENABLED);
        if (!$on) return null;
        return ['code'=>'f201_'.$jenis,'doc_type'=>$jenis==='kelahiran'?($add?'formulir_kelahiran':'formulir'):($add?'formulir_kematian':'formulir_f201'),
            'title'=>'Formulir F-2.01 '.($jenis==='kelahiran'?'Kelahiran':'Kematian'),
            'statement'=>'Saya menyatakan bahwa seluruh data yang saya isi di atas adalah benar dan saya bertanggung jawab sepenuhnya atas kebenaran data tersebut.',
            'preview'=>true];
    }

    public static function all(string $role): array
    {
        $add=$role==='petugas_desa';
        $parent=['nama_ayah','nik_ayah','nama_ibu','nik_ibu','nama_saksi1','nik_saksi1','nama_saksi2','nik_saksi2'];
        $move=['no_kk','nama_kepalaKeluarga','alamat_asal','alamat_tujuan','alasan_pindah','anggotaKeluarga'];
        $defs=[
            'kk'=>['tb_kartukeluarga','Kartu Keluarga','nama_kepalaKeluarga', ['dusun','nama_kepalaKeluarga','anggotaKeluarga'], ['dusun','nama_kepalaKeluarga','anggotaKeluarga'],
                $add?['formulir_f101','kk_lama']:['formulir_f101','kk_lama_atau_surat_kehilangan','foto_selfie'],
                $add?['buku_nikah','ijazah','surat_kerja','lainnya']:['ktp','surat_nikah','akta_lahir','akta_kematian','surat_pindah','lainnya']],
            'kelahiran'=>['tb_akta_kelahiran','Akta Kelahiran','nama_bayi',array_merge(['nama_bayi','tempat_lahir','tanggal_lahir','waktu','jenis_kelamin','urutan_kelahiran'],$parent),
                ['nama_bayi','tempat_lahir','tanggal_lahir','waktu','jenis_kelamin','urutan_kelahiran','nama_ayah','nik_ayah','nama_ibu','nik_ibu','nama_saksi1','nik_saksi1'],
                $add?['formulir_kelahiran','surat_keterangan_lahir','buku_nikah']:['formulir','surat_keterangan','buku_nikah','foto_selfie'], ['kk','suket_kehilangan_kk','ktp_ortu','lainnya']],
            'kematian'=>['tb_akta_kematian','Akta Kematian','nama_meninggal',array_merge(['dusun','nama_meninggal','nik_meninggal','tanggal_kematian','jam_kematian','anak_ke','tempat'],$parent),
                array_merge(['dusun','nama_meninggal','nik_meninggal','tanggal_kematian','jam_kematian','anak_ke','tempat'], $add?$parent:['nama_ayah','nama_ibu','nama_saksi1','nik_saksi1','nama_saksi2','nik_saksi2']),
                $add?['formulir_kematian','surat_keterangan_kematian','kk_ktp_meninggal']:['formulir_f201','surat_kematian','identitas_meninggal','foto_selfie'],
                $add?['surat_keterangan_hilang','akta_lahir','akta_kawin','ktp_ahli_waris','surat_kuasa','lainnya']:['ktp_ayah','ktp_ibu','ktp_saksi1','ktp_saksi2','lainnya']],
            'pindah'=>['tb_pindah_alamat','Pindah Alamat','nama_kepalaKeluarga',$move,$move,
                $add?['formulir_pindah','foto_pemohon','kk_ktp']:['formulir_f103','kk_ktp_hilang','foto_pemohon'], $add?['buku_nikah','surat_kerja','lainnya']:['buku_nikah','akta_lahir','surat_pindah','surat_kuasa','lainnya']],
            'pindah_online'=>['tb_pindah_online','Pindah Masuk','nama_kepalaKeluarga',$move,$move,['formulir_pindah','kk_ktp','foto_pemohon'],$add?['buku_nikah','surat_kerja','lainnya']:['buku_nikah','lainnya']],
            'peristiwa'=>['tb_laporan_peristiwa','Laporan Peristiwa','nama_subjek',['jenis_peristiwa','nama_subjek','nik_subjek','tempat_lahir_mati','tanggal_lahir_mati','nama_ayah','nama_ibu'],
                ['jenis_peristiwa','nama_subjek','tempat_lahir_mati','tanggal_lahir_mati','nama_ayah','nama_ibu'],['foto_selfie'],['surat_keterangan_lahir','kk','ktp','akta_lahir','akta_kematian','ijazah','buku_nikah','lainnya']],
        ];
        $out=[];
        foreach ($defs as $code=>$d) {
            $required=array_merge(['id_kecamatan','id_desa'],$d[4]);
            if ($code==='kelahiran' || ($add && in_array($code,['kk','kematian','pindah'],true))) $required[]='keterangan';
            if ($add && $code==='kelahiran') $required=array_values(array_diff($required,['waktu','urutan_kelahiran']));
            $out[$code]=['code'=>$code,'table'=>$d[0],'name'=>$d[1],'subject'=>$d[2], 'id_column'=>$code==='peristiwa'?'id_lapor':'id',
                'fields'=>array_merge(['id_kecamatan','id_desa'],$d[3],['keterangan']), 'required_fields'=>$required,
                'required_documents'=>$d[5], 'optional_documents'=>$d[6], 'required_document_groups'=>$code==='kelahiran'?[['kk','suket_kehilangan_kk']]:[],
                // Laporan peristiwa baru dibuat petugas dasawisma lewat web (user_dasawisma), bukan dari aplikasi:
                // warga hanya memantau/memperbaiki laporan lamanya, ADD menangani laporan di wilayahnya.
                'can_create'=>$code!=='peristiwa', 'max_file_bytes'=>Uploads::MAX_IMAGE_BYTES,
                'max_stored_file_bytes'=>Uploads::MAX_STORED_IMAGE_BYTES,
                'max_image_pixels'=>Uploads::MAX_IMAGE_PIXELS, 'max_image_dimension'=>Uploads::MAX_IMAGE_DIMENSION,
                'mime_types'=>Uploads::MIME_TYPES];
        }
        // Formulir digital (kk.php): pemohon memilih jenis permohonan dan menandatangani, server menyusun
        // F-1.01, sehingga unggahan formulir_f101 tidak lagi diminta maupun diterima. Hanya kategori bawaan
        // (KK Baru) yang memakai F-1.01; kategori lain menimpa isian dan dokumennya sendiri di bawah.
        $digital=self::digitalForm($role);
        if ($digital) {
            $out['kk']['fields']=array_merge(array_diff($out['kk']['fields'],['keterangan']),['jenis_permohonan','keterangan']);
            $out['kk']['required_fields'][]='jenis_permohonan';
            foreach (['required_documents','optional_documents'] as $k) $out['kk'][$k]=array_values(array_diff($out['kk'][$k],['formulir_f101']));
        }
        // Kategori mengikuti website: tabel yang sama, dibedakan kolom kategori. Kategori bawaan memakai
        // definisi di atas, sehingga klien yang belum mengirim kategori tetap berperilaku seperti dulu.
        $out['kk']=self::withCategories($out['kk'],'kategori_layanan',\KK_KATEGORI_DEFAULT,\siprima_kk_kategori_options(),[
            'kk_hilang'=>['fields'=>['nama_kepalaKeluarga','nik_subjek'],'required_fields'=>['nama_kepalaKeluarga','nik_subjek']]+self::kkDocuments('kk_hilang'),
            'cetak_biodata'=>['fields'=>['anggotaKeluarga'],'required_fields'=>['anggotaKeluarga']]+self::kkDocuments('cetak_biodata'),
            'perubahan_data'=>['fields'=>['anggotaKeluarga'],'required_fields'=>['anggotaKeluarga']]+self::kkDocuments('perubahan_data'),
        ]);
        // Hanya di kategori, bukan tingkat atas: resolve() menggabungkan tingkat atas ke setiap kategori.
        if ($digital) $out['kk']['categories'][\KK_KATEGORI_DEFAULT]['digital_form']=self::F101_FORM;
        $birth=$out['kelahiran']; $proof=$add?'surat_keterangan_lahir':'surat_keterangan';
        // F-2.01 digital (akta_kelahiran.php): empat isian tambahan wajib dan blanko formulir tidak diunggah lagi.
        // Kategori hilang menimpa isian dan dokumennya sendiri, jadi tetap tanpa formulir seperti website.
        $birthForm=self::f201Form('kelahiran',$add);
        if ($birthForm) {
            array_splice($birth['fields'],array_search('urutan_kelahiran',$birth['fields'],true)+1,0,self::F201_BIRTH);
            $birth['required_fields']=array_merge($birth['required_fields'],self::F201_BIRTH);
            $birth['required_documents']=array_values(array_diff($birth['required_documents'],[$birthForm['doc_type']]));
        }
        $out['kelahiran']=self::withCategories($birth,'jenis_permohonan',\AKTA_KELAHIRAN_JENIS_DEFAULT,\siprima_akta_kelahiran_jenis_options(),[
            'baru_sudah_nik'=>['add_fields'=>['nik_subjek'],'add_required'=>['nik_subjek']],
            // Akta lama menggantikan surat keterangan lahir sebagai bukti, sama seperti form website.
            'pembaruan'=>['add_fields'=>['nik_subjek','nomor_akta_lama'],'add_required'=>['nik_subjek','nomor_akta_lama'],
                'required_documents'=>array_map(static fn($d)=>$d===$proof?($add?'akta_lahir_lama':'akta_lama'):$d,$birth['required_documents'])],
            'hilang'=>['fields'=>['nama_bayi','nik_subjek','no_suket_kehilangan','nomor_akta_lama'],'required_fields'=>['nama_bayi','nik_subjek','no_suket_kehilangan','keterangan'],
                'required_documents'=>['suket_kehilangan_polisi','foto_selfie'],'optional_documents'=>['kk','lainnya'],'required_document_groups'=>[]],
        ]);
        if ($birthForm) foreach (array_keys($out['kelahiran']['categories']) as $c) if ($c!=='hilang') $out['kelahiran']['categories'][$c]['digital_form']=$birthForm;
        if ($deathForm=self::f201Form('kematian',$add)) {
            $out['kematian']['required_documents']=array_values(array_diff($out['kematian']['required_documents'],[$deathForm['doc_type']]));
            $out['kematian']['digital_form']=$deathForm;
        }
        // Sakelar Admin -> Aktivasi Layanan, hanya untuk pengajuan baru: metadata() menurunkan can_create untuk klien
        // dan Applications::create menolak dengan SERVICE_DISABLED. Unggahan, edit, dan ajukan ulang tidak membacanya.
        $pintu=$add?'add':'umum';
        foreach (self::LAYANAN_AKTIF as $code=>$key) {
            $out[$code]['active']=\layanan_aktif_is($pintu,$key);
            foreach (array_keys($out[$code]['categories']??[]) as $c) $out[$code]['categories'][$c]['active']=\layanan_aktif_is($pintu,$key,(string)$c);
        }
        return $out;
    }

    // Dokumen kategori KK diambil dari konfigurasi website agar kedua kanal memakai daftar yang sama.
    private static function kkDocuments(string $category): array
    {
        $required=array_keys(\siprima_kk_layanan_config($category)['wajib']);
        return ['required_documents'=>$required,'optional_documents'=>array_values(array_diff(['lainnya'],$required)),'required_document_groups'=>[]];
    }

    /**
     * Menambahkan daftar kategori ke layanan. Override 'fields'/'required_fields' mengganti isian kategori
     * bawaan, sedangkan 'add_fields'/'add_required' menambahkannya. Wilayah dan keterangan selalu ada.
     */
    private static function withCategories(array $s, string $field, string $default, array $labels, array $overrides): array
    {
        $s['category_field']=$field; $s['default_category']=$default; $s['categories']=[];
        foreach ($labels as $code=>$label) {
            $o=$overrides[$code]??[];
            $c=['label'=>$label,
                'fields'=>isset($o['fields'])?array_merge(['id_kecamatan','id_desa'],$o['fields'],['keterangan']):array_merge($s['fields'],$o['add_fields']??[]),
                'required_fields'=>isset($o['required_fields'])?array_merge(['id_kecamatan','id_desa'],$o['required_fields']):array_merge($s['required_fields'],$o['add_required']??[])];
            foreach (['required_documents','optional_documents','required_document_groups'] as $k) $c[$k]=$o[$k]??$s[$k];
            $c['fields'][]=$field;
            $s['categories'][$code]=$c;
        }
        $s['fields'][]=$field;
        return $s;
    }

    /** Layanan dengan isian dan dokumen milik satu kategori. Kosong berarti kategori bawaan. */
    public static function resolve(array $s, ?string $category): array
    {
        if (empty($s['categories'])) return $s;
        $category=($category===null || $category==='')?$s['default_category']:$category;
        $c=$s['categories'][$category]??fail(422,'VALIDATION_ERROR','Kategori layanan tidak dikenali.',[$s['category_field']=>'Pilih kategori dari katalog.']);
        unset($c['label']);
        return array_merge($s,$c,['category'=>$category]);
    }

    public static function categoryOf(array $s, array $fields): ?string
    { return empty($s['categories'])?null:text($fields,$s['category_field'],32,false); }

    /** Satu varian per kategori (atau layanan itu sendiri bila tanpa kategori). */
    public static function variants(array $s): array
    { return empty($s['categories'])?[$s]:array_map(static fn($code)=>self::resolve($s,(string)$code),array_keys($s['categories'])); }

    // Kolom yang dapat ditulis layanan pada kategori mana pun, termasuk nama/NIK yang disalin dari orang pertama.
    public static function storedFields(array $s): array
    {
        $fields=array_merge(...array_map(static fn($v)=>$v['fields'],self::variants($s)));
        if ($s['code']==='kk') array_push($fields,'nama_kepalaKeluarga','nik_subjek');
        return array_values(array_unique($fields));
    }

    /** Nama kolom tabel untuk isian API yang namanya berbeda. */
    public static function column(string $field): string
    { return ['waktu'=>'Waktu','berat_bayi'=>'berat_bayi_gram','panjang_bayi'=>'panjang_bayi_mm'][$field]??$field; }

    /** Nilai isian API dari baris tabel. Berat/panjang tampil kg/cm seperti edit_permohonan_akta_kelahiran.php. */
    public static function storedValue(array $row, string $field): mixed
    {
        $v=$row[self::column($field)]??null;
        if ($v===null || $v==='') return $v;
        return match ($field) {
            'berat_bayi'=>number_format((int)$v/1000,2,',',''),
            'panjang_bayi'=>number_format((int)$v/10,1,',',''),
            'id_kecamatan','id_desa','urutan_kelahiran','anak_ke','jenis_kelahiran','penolong_kelahiran'=>(int)$v,
            default=>$v,
        };
    }

    // Jenis dokumen yang boleh diunggah sebelum kategori diketahui; pengecekan per kategori terjadi saat dilampirkan.
    public static function documentTypes(array $s): array
    {
        $types=[];
        foreach (self::variants($s) as $v) $types=array_merge($types,$v['required_documents'],$v['optional_documents'],...$v['required_document_groups']);
        return array_values(array_unique($types));
    }

    public static function get(string $code, string $role): array
    { return self::all($role)[$code] ?? fail(404,'SERVICE_NOT_FOUND','Layanan tidak ditemukan.'); }

    public static function metadata(array $service): array
    {
        foreach ($service['categories']??[] as $code=>$c) $service['categories'][$code]['field_schema']=self::fieldSchema(self::resolve($service,(string)$code));
        $service['field_schema']=self::fieldSchema(self::resolve($service,null));
        // Aktivasi Layanan: klien menyembunyikan pengajuan baru untuk layanan/kategori yang dinonaktifkan admin.
        foreach ($service['categories']??[] as $code=>$c) {
            $service['categories'][$code]['can_create']=$service['can_create'] && ($c['active']??true);
            unset($service['categories'][$code]['active']);
        }
        $service['can_create']=$service['can_create'] && ($service['active']??true);
        unset($service['table'],$service['id_column'],$service['subject'],$service['category'],$service['active']);
        return $service;
    }

    /** Pengajuan baru untuk layanan (atau kategori hasil resolve()) yang dinonaktifkan admin ditolak. */
    public static function guardActive(array $s): void
    {
        if ($s['active']??true) return;
        $label=$s['name'].(isset($s['category'])?' - '.$s['categories'][$s['category']]['label']:'');
        fail(403,'SERVICE_DISABLED','Layanan '.$label.' sementara tidak tersedia untuk pengajuan baru.');
    }

    // Isian per orang pada daftar anggota. KK mengikuti kartu anggota website; pindah tetap tiga isian bebas.
    private static function memberFields(array $service): array
    {
        if ($service['code']!=='kk') return ['nama','nik','hubungan'];
        $base=array_merge(['nama','nik','hubungan'],array_keys(\siprima_f101_field_opsional()));
        return match ($service['category']) {
            'cetak_biodata'=>['nama','nik'],
            'perubahan_data'=>array_merge($base,array_keys(\siprima_kk_perubahan_field_tambahan())),
            default=>$base,
        };
    }

    public static function fieldSchema(array $service): array
    {
        $out=[];
        foreach ($service['fields'] as $f) {
            $schema=['type'=>'string','max_length'=>self::maxLength($f),'required'=>in_array($f,$service['required_fields'],true)];
            if (in_array($f,['id_kecamatan','id_desa','urutan_kelahiran','anak_ke'],true)) $schema=['type'=>'integer','minimum'=>1,'required'=>$schema['required']];
            if ($f==='anak_ke') $schema['maximum']=20;
            if (str_starts_with($f,'nik_') || $f==='no_kk') $schema['pattern']='^[0-9]{16}$';
            if (str_starts_with($f,'tanggal_')) $schema['format']='date';
            if (in_array($f,['waktu','jam_kematian'],true)) $schema['pattern']='^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$';
            if ($f==='jenis_kelamin') $schema['enum']=['L','P'];
            if ($f==='jenis_peristiwa') $schema['enum']=['lahir','mati','rentan_adminduk'];
            // Pilihan F-2.01 dengan label website (kode => label), agar klien tidak menyalin teks pilihan.
            if ($f==='jenis_kelahiran') $schema=['type'=>'integer','required'=>$schema['required'],'options'=>(object)\siprima_f201_jenis_kelahiran_options()];
            if ($f==='penolong_kelahiran') $schema=['type'=>'integer','required'=>$schema['required'],'options'=>(object)\siprima_f201_penolong_options()];
            if ($f==='berat_bayi' || $f==='panjang_bayi') $schema+=['pattern'=>'^[0-9]{1,3}([.,][0-9]{1,3})?$','unit'=>$f==='berat_bayi'?'kg':'cm'];
            // Pilihan yang tampil di kk.php; validate() tetap menerima daftar lengkap seperti validator web.
            if ($f==='jenis_permohonan' && $service['code']==='kk') $schema['enum']=\siprima_f101_jenis_permohonan_pilihan();
            if ($f===($service['category_field']??null)) $schema=['type'=>'string','enum'=>array_keys($service['categories']),'required'=>false,'default'=>$service['default_category']];
            if ($f==='anggotaKeluarga') {
                $category=$service['category']??null; $items=self::memberFields($service); $enums=[];
                if ($service['code']==='kk') foreach (['hubungan'=>'siprima_f101_hubungan_options']+\siprima_f101_enum_sources() as $k=>$fn) if (in_array($k,$items,true)) $enums[$k]=('\\'.$fn)();
                $schema=['type'=>'array','min_items'=>1,'max_items'=>50,'required'=>true,'item_fields'=>$items,
                    'item_required'=>in_array($category,['cetak_biodata','perubahan_data'],true)?['nama','nik']:['nama'],'item_enums'=>(object)$enums,
                    // Label isian per orang dari website, agar klien tidak menyalin teks label.
                    'item_labels'=>(object)array_intersect_key(['nama'=>'Nama','nik'=>'NIK','hubungan'=>'Hubungan Keluarga']+\siprima_f101_field_opsional()+\siprima_kk_perubahan_field_tambahan(),array_flip($items))];
            }
            $out[$f]=$schema;
        }
        return $out;
    }

    private static function maxLength(string $f): int
    { return (str_starts_with($f,'nik_') || $f==='no_kk') ? 16 : ($f==='jenis_permohonan' ? 32 : (in_array($f,['alamat_asal','alamat_tujuan','alasan_pindah','keterangan'],true)?255:100)); }

    public static function validate(array $input, array $service): array
    {
        only($input,$service['fields']); $out=[];
        $people=$service['code']==='kk' && in_array('anggotaKeluarga',$service['fields'],true);
        foreach ($service['fields'] as $field) {
            $required=in_array($field,$service['required_fields'],true);
            if ($field===($service['category_field']??null)) { $out[$field]=$service['category']; continue; }
            // Daftar per orang divalidasi setelah keterangan terbaca, memakai validator website.
            if ($field==='anggotaKeluarga' && $people) continue;
            if (in_array($field,self::F201_BIRTH,true)) continue; // divalidasi bersama oleh birthForm()
            if ($field==='anggotaKeluarga') {
                $members=$input[$field]??null;
                if (!is_array($members) || !array_is_list($members) || !$members || count($members)>50) fail(422,'VALIDATION_ERROR','Isi 1–50 anggota keluarga.',[$field=>'Daftar anggota tidak valid.']);
                $out[$field]=[];
                foreach ($members as $i=>$m) {
                    if (!is_array($m)) fail(422,'VALIDATION_ERROR','Anggota tidak valid.',["$field.$i"=>'Objek diperlukan.']);
                    only($m,['nama','nik','hubungan']);
                    $name=text($m,'nama'); $nik=text($m,'nik',16,false); $relation=text($m,'hubungan',100,false);
                    if ($nik!=='' && !preg_match('/^[0-9]{16}$/D',$nik)) fail(422,'VALIDATION_ERROR','NIK harus 16 digit.',["$field.$i.nik"=>'Gunakan 16 digit angka.']);
                    $out[$field][]=['nama'=>$name,'nik'=>$nik,'hubungan'=>$relation];
                }
                continue;
            }
            if (in_array($field,['id_kecamatan','id_desa','urutan_kelahiran','anak_ke'],true)) {
                $out[$field]=!$required && in_array($input[$field]??null,[null,''],true)?null:integer($input[$field]??null,$field);
                if ($field==='anak_ke' && $out[$field]>20) fail(422,'VALIDATION_ERROR','Anak ke- tidak valid.',[$field=>'Gunakan angka 1 sampai 20.']);
                continue;
            }
            $v=text($input,$field,self::maxLength($field),$required);
            if ($v!=='' && (str_starts_with($field,'nik_') || $field==='no_kk') && !preg_match('/^[0-9]{16}$/D',$v)) fail(422,'VALIDATION_ERROR','NIK/KK harus 16 digit.',[$field=>'Gunakan 16 digit angka.']);
            if ($v!=='' && str_starts_with($field,'tanggal_')) {
                $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v);
                if (!$d || $d->format('Y-m-d')!==$v || (in_array($service['code'],['peristiwa','kematian'],true) && $v>date('Y-m-d'))) fail(422,'VALIDATION_ERROR','Tanggal tidak valid.',[$field=>'Gunakan tanggal yang valid.']);
            }
            if ($v!=='' && in_array($field,['waktu','jam_kematian'],true) && !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/D',$v)) fail(422,'VALIDATION_ERROR','Waktu tidak valid.',[$field=>'Gunakan HH:MM.']);
            if (($field==='jenis_kelamin' && !in_array($v,['L','P'],true)) || ($field==='jenis_peristiwa' && !in_array($v,['lahir','mati','rentan_adminduk'],true))
                || ($field==='jenis_permohonan' && $service['code']==='kk' && !in_array($v,\siprima_f101_jenis_permohonan_options(),true))) fail(422,'VALIDATION_ERROR','Pilihan tidak valid.',[$field=>'Pilih nilai dari katalog.']);
            $out[$field]=$v;
        }
        if (in_array('berat_bayi',$service['fields'],true)) $out=self::birthForm($input,$out);
        return $people?self::people($input,$service,$out):$out;
    }

    /**
     * Isian F-2.01 kelahiran memakai validator website. Hasilnya berbentuk kolom tabel
     * (berat_bayi_gram, panjang_bayi_mm) agar konversi kg/cm hanya terjadi di sini.
     */
    private static function birthForm(array $input, array $out): array
    {
        $post=[];
        foreach (self::F201_BIRTH as $f) {
            $v=$input[$f]??'';
            if (is_int($v) && in_array($f,['jenis_kelahiran','penolong_kelahiran'],true)) $v=(string)$v;
            if (!is_string($v)) fail(422,'VALIDATION_ERROR','Periksa isian Anda.',[$f=>'Isian tidak valid.']);
            $post[$f]=trim($v);
        }
        $errors=\siprima_f201_validate_fields($post,$valid);
        if ($errors) {
            // Validator mengisi null untuk isian yang gagal, dengan urutan pesan yang sama.
            $failed=array_keys(array_filter($valid,static fn($v)=>$v===null));
            $keys=array_map(static fn($k)=>['berat_bayi_gram'=>'berat_bayi','panjang_bayi_mm'=>'panjang_bayi'][$k]??$k,$failed);
            fail(422,'VALIDATION_ERROR',$errors[0],array_combine($keys,$errors));
        }
        return $out+$valid;
    }

    // Nilai lama/klien yang hanya beda huruf besar-kecil dipetakan ke pilihan baku website.
    private static function relation(string $v): string
    {
        foreach (\siprima_f101_hubungan_options() as $option) if (strcasecmp($v,$option)===0) return $option;
        return $v;
    }

    /**
     * Daftar orang pada layanan KK: isian diubah ke bentuk POST website lalu divalidasi dengan validator
     * yang sama (pilihan hubungan, data opsional F-1.01, aturan kategori). Untuk cetak biodata dan
     * perubahan data, orang pertama disalin ke nama_kepalaKeluarga/nik_subjek seperti website.
     */
    private static function people(array $input, array $service, array $out): array
    {
        $field='anggotaKeluarga'; $members=$input[$field]??null; $keys=self::memberFields($service);
        if (!is_array($members) || !array_is_list($members) || !$members || count($members)>\SIPRIMA_F101_MAX_ANGGOTA) fail(422,'VALIDATION_ERROR','Isi 1–50 orang.',[$field=>'Daftar orang tidak valid.']);
        $post=[];
        foreach ($keys as $k) $post['anggota_'.$k]=[];
        foreach ($members as $i=>$m) {
            if (!is_array($m)) fail(422,'VALIDATION_ERROR','Data orang tidak valid.',["$field.$i"=>'Objek diperlukan.']);
            only($m,$keys);
            // Validator KK Baru website melewati baris tanpa nama; API tetap mewajibkannya.
            foreach ($keys as $k) { $v=text($m,$k,100,$k==='nama'); $post['anggota_'.$k][]=$k==='hubungan'?self::relation($v):$v; }
        }
        $errors=match ($service['category']) {
            'cetak_biodata'=>\siprima_kk_biodata_validasi($post,$list),
            'perubahan_data'=>\siprima_kk_perubahan_validasi($post,$out['keterangan']??'',$list),
            default=>\siprima_f101_validate_anggota($post,$list),
        };
        if ($errors) fail(422,'VALIDATION_ERROR',$errors[0],[$field=>implode(' ',$errors)]);
        $out[$field]=$list;
        if ($service['category']!==\KK_KATEGORI_DEFAULT) { $out['nama_kepalaKeluarga']=$list[0]['nama']; $out['nik_subjek']=$list[0]['nik']; }
        return $out;
    }

    public static function region(\mysqli $db, array $fields, ?array $user = null): array
    {
        $k=integer($fields['id_kecamatan']??null,'id_kecamatan'); $d=integer($fields['id_desa']??null,'id_desa');
        if ($user && $user['role']==='petugas_desa' && ($k!==(int)$user['id_kecamatan'] || $d!==(int)$user['id_desa'])) fail(403,'REGION_FORBIDDEN','Wilayah harus sesuai penugasan akun.');
        $r=one($db,'SELECT k.nama_kecamatan,d.nama_desa FROM tb_desa d JOIN tb_kecamatan k ON k.id=d.kecamatan_id WHERE d.id=? AND k.id=?',[$d,$k]);
        if (!$r) fail(422,'VALIDATION_ERROR','Desa tidak sesuai kecamatan.',['id_desa'=>'Pilih desa pada kecamatan yang benar.']);
        return $r;
    }

    public static function availability(\mysqli $db): array
    {
        try {
            $record=one($db,'SELECT payload FROM tb_service_settings WHERE id=1');
            $settings=json_decode($record['payload']??'',true,32,JSON_THROW_ON_ERROR); \service_hours_validate($settings);
        } catch (\Throwable $e) { $settings=\service_hours_defaults(); $settings['unavailable']=true; }
        $status=\service_hours_status(null,$settings);
        return $status+['can_create'=>$status['is_open'],'server_time'=>date(DATE_ATOM),'notice'=>\service_hours_event_notice(null,$settings)];
    }

    public static function guard(\mysqli $db): void
    {
        $s=self::availability($db);
        if (!$s['is_open']) fail($s['closed_reason']==='unavailable'?503:403,'SERVICE_CLOSED',\service_hours_closed_message($s));
    }
}
