<?php

namespace App\Platform;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** One organization and one Meta phone number per client. */
final class ChatCloud
{
    private string $base;
    private string $token;

    public function __construct(private object $channel)
    {
        if (!preg_match('/\Av\d{1,3}\.\d+\z/', $channel->version)
            || !ctype_digit($channel->number_id) || !ctype_digit($channel->waba_id)) {
            throw new ChatError('invalid_config');
        }
        $this->base = 'https://graph.facebook.com/'.$channel->version;
        $this->token = decrypt($channel->credentials)['token'];
    }

    private function client()
    {
        return Http::withToken($this->token)->withoutRedirecting()->connectTimeout(4)->timeout(15);
    }

    private function check(Response $response): Response
    {
        if (!$response->successful()) {
            $code = (int)$response->json('error.code', 0);
            throw new ChatError('meta_'.$response->status().'_'.$code,
                $response->serverError() || $response->status() === 429);
        }
        return $response;
    }

    public function image(string $id): string
    {
        if (!ctype_digit($id)) {
            throw new ChatError('bad_media_id');
        }
        $metadata = $this->check($this->client()->get($this->base.'/'.$id, [
            'phone_number_id' => $this->channel->number_id,
        ]))->json();
        $url = $metadata['url'] ?? '';
        if (!preg_match('~\Ahttps://lookaside\.(?:fbsbx|facebook)\.com/~i', $url)
            || !in_array($metadata['mime_type'] ?? null, ['image/jpeg','image/png'], true)
            || ($metadata['file_size'] ?? 0) > 5242880) {
            throw new ChatError('unsupported_image');
        }

        $sink = fopen('php://memory', 'w+b');
        try {
            $response = $this->client()->withOptions([
                'sink' => $sink,
                'progress' => static function ($total, $downloaded) {
                    if (max($total, $downloaded) > 5242880) {
                        throw new ChatError('image_too_large');
                    }
                },
            ])->get($url);
            $bytes = $this->check($response)->body();
            if (strlen($bytes) > 5242880 || $bytes === '') {
                throw new ChatError('bad_media');
            }
            return $bytes;
        } finally {
            if (is_resource($sink)) {
                fclose($sink);
            }
        }
    }

    public function upload(string $bytes, string $filename): string
    {
        $response = $this->client()->attach('file', $bytes, $filename, ['Content-Type'=>'application/pdf'])
            ->post($this->base.'/'.$this->channel->number_id.'/media', [
                'messaging_product' => 'whatsapp', 'type' => 'application/pdf',
            ]);
        $id = (string)$this->check($response)->json('id');
        if (!ctype_digit($id)) {
            throw new ChatError('upload_not_confirmed');
        }
        return $id;
    }

    public function send(string $phone, array $message, string $callback): string
    {
        try {
            $response = $this->client()->post($this->base.'/'.$this->channel->number_id.'/messages', [
                'messaging_product'=>'whatsapp',
                'to'=>ltrim($phone,'+'),
                'biz_opaque_callback_data'=>$callback,
            ] + $message);
        } catch (Throwable) {
            // The request may have been accepted. Never replay blindly.
            throw new ChatError('acceptance_unknown');
        }
        $id = (string)$this->check($response)->json('messages.0.id');
        if ($id === '' || strlen($id) > 191) {
            throw new ChatError('acceptance_unknown');
        }
        return $id;
    }

    public function submit(object $template, ?string $handle): array
    {
        $components = [];
        if ($template->kind === 'receipt') {
            if (!$handle) {
                throw new ChatError('sample_pdf_handle_required');
            }
            $components[] = ['type'=>'HEADER','format'=>'DOCUMENT','example'=>['header_handle'=>[$handle]]];
        }
        $body = ['type'=>'BODY','text'=>$template->body];
        if (in_array($template->kind, ['reminder','follow_up'], true)) {
            $body['example'] = ['body_text'=>[['Sample account', 'INR 300.00', '2027-01-15']]];
        }
        $components[] = $body;
        $response = $this->client()->post($this->base.'/'.$this->channel->waba_id.'/message_templates', [
            'name'=>$template->name, 'language'=>$template->language,
            'category'=>'UTILITY', 'components'=>$components,
        ]);
        $result = $this->check($response)->json();
        if (!ctype_digit((string)($result['id'] ?? ''))) {
            throw new ChatError('submission_not_confirmed');
        }
        return $result;
    }

    public function status(object $template): array
    {
        $response = $this->client()->get($this->base.'/'.$this->channel->waba_id.'/message_templates', [
            'name'=>$template->name, 'language'=>$template->language, 'fields'=>'id,name,language,status,components',
        ]);
        foreach ($this->check($response)->json('data', []) as $row) {
            if ($row['name'] !== $template->name || $row['language'] !== $template->language) {
                continue;
            }
            $parts = collect($row['components'])->keyBy('type');
            if (($parts['BODY']['text'] ?? '') !== $template->body
                || ($template->kind === 'receipt' && ($parts['HEADER']['format'] ?? '') !== 'DOCUMENT')) {
                throw new ChatError('template_content_mismatch');
            }
            return $row;
        }
        throw new ChatError('template_not_found');
    }
}
