<?php

namespace App\Services;

use App\Config\Config;
use RuntimeException;
use Closure;

final class ReceiptStorage
{
    private const TYPES=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    public function __construct(private ?Closure $moveFile=null){}

    public function store(array $file): array
    {
        $error=(int)($file['error']??UPLOAD_ERR_NO_FILE);
        if($error===UPLOAD_ERR_INI_SIZE||$error===UPLOAD_ERR_FORM_SIZE)throw new SpinException('RECEIPT_TOO_LARGE','Le ticket dépasse la taille maximale autorisée.',413);
        if($error!==UPLOAD_ERR_OK)throw new SpinException('RECEIPT_INVALID_IMAGE','Le téléversement du ticket a échoué.',422);
        $tmp=(string)($file['tmp_name']??'');$size=is_file($tmp)?filesize($tmp):false;$maximum=(int)Config::get('app.receipt_upload_max_bytes',8388608);
        if($size===false||$size<1)throw new SpinException('RECEIPT_INVALID_IMAGE','Le fichier du ticket est vide ou invalide.',422);
        if($size>$maximum)throw new SpinException('RECEIPT_TOO_LARGE','Le ticket dépasse la taille maximale autorisée.',413);
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if(!is_string($mime)||!isset(self::TYPES[$mime])||@getimagesize($tmp)===false)throw new SpinException('RECEIPT_INVALID_IMAGE','Le ticket doit être une image JPEG, PNG ou WebP valide.',422);
        $directory=$this->directory();
        if(!is_dir($directory)&&!@mkdir($directory,0770,true)&&!is_dir($directory))throw new RuntimeException('Private receipt directory could not be created.');
        if(!is_writable($directory))throw new RuntimeException('Private receipt directory is not writable.');
        $filename=bin2hex(random_bytes(24)).'.'.self::TYPES[$mime];$target=$directory.DIRECTORY_SEPARATOR.$filename;
        $moved=$this->moveFile!==null?($this->moveFile)($tmp,$target):@move_uploaded_file($tmp,$target);
        if(!$moved)throw new RuntimeException('Receipt file could not be stored.');
        @chmod($target,0660);
        return ['path'=>$filename,'mime_type'=>$mime,'file_size'=>(int)$size];
    }

    public function absolutePath(string $storedPath): ?string
    {
        if(!preg_match('/^[a-f0-9]{48}\.(?:jpg|png|webp)$/',$storedPath))return null;
        $root=realpath($this->directory());$file=realpath($this->directory().DIRECTORY_SEPARATOR.$storedPath);
        return $root!==false&&$file!==false&&str_starts_with($file,$root.DIRECTORY_SEPARATOR)&&is_file($file)?$file:null;
    }

    public function delete(string $storedPath): void
    {
        $file=$this->absolutePath($storedPath);if($file!==null)@unlink($file);
    }

    private function directory(): string{return BASE_PATH.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'receipts';}
}

