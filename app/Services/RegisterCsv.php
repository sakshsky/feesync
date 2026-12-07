<?php
namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\DB;

final class RegisterCsv
{
    public function __construct(private FeeRegister $register) {}

    private function header(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/','_',strtolower(trim($s))), '_');
    }

    public function import(string $kind,string $path): array
    {
        $f=fopen($path,'rb');
        try {
            return DB::transaction(function () use ($kind,$f) {
                rewind($f);
                $head=fgetcsv($f,0,',','"','');
                if (!$head || $head===[null]) { throw new DomainException('The CSV needs a header row.'); }
                $head[0]=preg_replace('/^\xEF\xBB\xBF/','',$head[0]);
                $headers=array_map($this->header(...),$head);
                if (in_array('',$headers,true) || count($headers)!==count(array_unique($headers))) {
                    throw new DomainException('Headers must be present and unique.');
                }
                if (array_diff(FeeRegister::HEADERS[$kind],$headers)) {
                    throw new DomainException('Required headers: '.implode(', ',FeeRegister::HEADERS[$kind]));
                }
                $number=1; $processed=0;
                while (($fields=fgetcsv($f,0,',','"',''))!==false) {
                    $number++;
                    if ($number>5001) {throw new DomainException('Use files of up to 5,000 rows.');}
                    if ($fields===[null]) {continue;}
                    if (count($fields)!==count($headers)) {throw new DomainException("Row {$number} has the wrong number of columns.");}
                    $fields=array_map(function ($v) {
                        $v=trim($v);
                        if (!mb_check_encoding($v,'UTF-8')) {throw new DomainException('Save the CSV as UTF-8.');}
                        return preg_match("/^'(?:[=+@'\\-]|\\s)/u",$v) ? substr($v,1) : $v;
                    },$fields);
                    $r=array_combine($headers,$fields);
                    try {
                        $r=array_intersect_key($r,array_flip(FeeRegister::HEADERS[$kind]));
                        match ($kind) {
                            'students'=>$this->register->student($r), 'families'=>$this->register->family($r), 'fees'=>$this->register->fee($r),
                        };
                    } catch (DomainException $e) {throw new DomainException("Row {$number}: ".$e->getMessage());}
                    $processed++;
                }
                return compact('processed');
            },3);
        } finally { fclose($f); }
    }

    public function write(string $kind,$stream,bool $template): void
    {
        fwrite($stream,"\xEF\xBB\xBF");
        fputcsv($stream,FeeRegister::HEADERS[$kind],',','"','');
        if ($template) {return;}
        foreach ($this->register->rows($kind)->cursor() as $row) {
            $values=array_map(function ($v) {
                $v=(string)$v;
                return preg_match("/^(?:\\s*[=+@\\-]|'|[\\t\\r\\n])/u",$v) ? "'".$v : $v;
            },array_values((array)$row));
            fputcsv($stream,$values,',','"','');
        }
    }
}
