<?php
namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\Http;

class WhatsAppCloud
{
    private function base(): string
    {
        $version=config('whatsapp.version');
        if (!preg_match('/\Av\d+\.\d+\z/',(string)$version) || !ctype_digit((string)config('whatsapp.number')) || !config('whatsapp.token')) {
            throw new DomainException('WhatsApp Cloud credentials are incomplete.');
        }
        return 'https://graph.facebook.com/'.$version;
    }

    private function http()
    {
        return Http::withToken(config('whatsapp.token'))->connectTimeout(5)->timeout(20)->withoutRedirecting();
    }

    public function send(string $phone,array $data): void
    {
        $url=$this->base().'/'.config('whatsapp.number').'/messages';
        $this->http()->post($url,['messaging_product'=>'whatsapp','to'=>$phone]+$data)->throw();
    }

    public function text(string $phone,string $text): void
    {
        $this->send($phone,['type'=>'text','text'=>['body'=>mb_substr($text,0,4000),'preview_url'=>false]]);
    }

}
