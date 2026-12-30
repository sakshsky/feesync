@extends('platform.layout')
@section('title','WhatsApp')
@section('content')
<div class="row">
    <h1>WhatsApp</h1>
    <span class="badge">{{ $enabled && $channel ? 'Channel enabled' : 'Delivery paused' }}</span>
</div>
<p class="muted">Local OCR reads incoming screenshots. FeeSync keeps the extracted fields. WhatsApp processes the original image under its own policy.</p>
@if(!$enabled)
    <p class="card">Delivery requires an active pilot or live workspace with WhatsApp enabled. Demo workspaces never send messages.</p>
@endif
@if($drafts->isNotEmpty())
<section class="card">
    <h2>Awaiting a selection</h2>
    <p>Confirm the correct {{ mb_strtolower($ctx->label('charge')) }} with the sender before assigning a report.</p>
    @foreach($drafts as $draft)
        <form class="row" method="post" action="{{ url('app/chat/assign/'.$draft->id) }}">
            @csrf
            <strong>#{{ $draft->id }} · {{ $draft->payer }}</strong>
            <span class="muted">{{ $draft->created_at }}</span>
            @if($draft->choices->count() && $ctx->role!=='viewer')
                <select name="charge" required aria-label="Choose an open item">
                    <option value="">Select {{ mb_strtolower($ctx->label('charge')) }}</option>
                    @foreach($draft->choices as $item)
                        <option value="{{ $item->id }}">{{ $item->unit_name }} · {{ $item->title }} · {{ $item->currency }} {{ number_format($item->amount-$item->paid_amount,2) }}</option>
                    @endforeach
                </select>
                <button>Assign for review</button>
            @elseif(!$draft->choices->count())
                <span>No open items. Check the account links.</span>
            @endif
        </form>
    @endforeach
</section>
@endif
@if($canConfigure)
<details class="card" @if(!$channel) open @endif>
    <summary><strong>Connect Meta Cloud API</strong></summary>
    <p>Set the callback to <code style="overflow-wrap:anywhere">{{ url('webhooks/whatsapp/'.$ctx->id) }}</code>. Subscribe to messages and template status updates.</p>
    <form method="post" action="{{ url('app/chat/channel') }}" autocomplete="off">
        @csrf
        <div class="grid">
            <label>Business account ID<input name="waba_id" inputmode="numeric" value="{{ $channel?->waba_id }}" required @readonly($channel)></label>
            <label>Phone number ID<input name="number_id" inputmode="numeric" value="{{ $channel?->number_id }}" required @readonly($channel)></label>
            <label>Graph version<input name="version" placeholder="v27.0" value="{{ $channel?->version }}" required></label>
            <label>Access token<input name="token" type="password" autocomplete="new-password" minlength="16" @required(!$channel)></label>
            <label>App secret<input name="secret" type="password" autocomplete="new-password" minlength="16" @required(!$channel)></label>
            <label>Webhook verify token<input name="verify" type="password" autocomplete="new-password" minlength="16" @required(!$channel)></label>
        </div>
        @if($channel)<p class="muted">Leave a secret blank to keep the saved value.</p>@endif
        <div class="grid">
            <label>Template language<input name="language" value="{{ $channel->language ?? 'en' }}" required></label>
            <label>Messages per 7 days<input type="number" min="1" max="100" name="weekly_limit" value="{{ $channel->weekly_limit ?? 3 }}" required></label>
            <label>From (IST)<input type="time" name="send_from" value="{{ $channel->send_from ?? '09:00' }}" required></label>
            <label>Until (IST)<input type="time" name="send_until" value="{{ $channel->send_until ?? '19:00' }}" required></label>
        </div>
        <p class="muted">The limit counts all outgoing messages, including receipts. Once reached, the next receipt waits until there is room.</p>
        <button>Save channel</button>
    </form>
</details>
@endif
<section class="card">
    <h2>Templates</h2>
    <p>Save a draft for each language you use. Meta approves the final wording. Use a new template name when replacing an approved version.</p>
    @if($canConfigure)
        <p class="muted">For reminders and follow-ups, use @{{1}} for the account and item, @{{2}} for the balance and @{{3}} for the due date. Other messages take plain text.</p>
        @foreach($defaults as $kind=>$body)
            @php($language=$channel->language ?? 'en')
            @php($saved=$templates->where('kind',$kind)->where('language',$language)->first())
            <details style="padding:.55rem 0">
                <summary><strong>{{ ucfirst(str_replace('_',' ',$kind)) }}</strong> · {{ $saved->status ?? 'New' }}</summary>
                <form method="post" action="{{ url('app/chat/template') }}">
                    @csrf
                    <input type="hidden" name="kind" value="{{ $kind }}">
                    <div class="grid">
                        <label>Name<input required name="name" value="{{ $saved->name ?? 'fs_'.$kind }}" pattern="[a-z0-9_]+"></label>
                        <label>Language code<input required name="language" value="{{ $language }}" placeholder="en"></label>
                    </div>
                    <label>Message<textarea name="body" required maxlength="1024" rows="3">{{ $saved->body ?? $body }}</textarea></label>
                    <button class="secondary">Save draft</button>
                </form>
            </details>
        @endforeach
    @endif
    @foreach($templates as $template)
        <div style="padding:1rem 0;border-top:1px solid #dde4e9">
            <strong>{{ $template->name }} · {{ $template->language }}</strong>
            <span class="badge">{{ $template->status }}</span>
            <p>{{ $template->body }}</p>
            @if($canConfigure && $channel)
                <form class="row" method="post" action="{{ url('app/chat/template/'.$template->id) }}">
                    @csrf
                    @if($template->status==='DRAFT')
                        @if($template->kind==='receipt')
                            <label>Meta sample PDF handle<input name="sample" placeholder="Use a synthetic sample only"></label>
                        @endif
                        <button name="operation" value="submit">Submit for approval</button>
                    @endif
                    <button class="secondary" name="operation" value="refresh">Refresh from Meta</button>
                </form>
            @endif
        </div>
    @endforeach
</section>
<section class="card">
    <h2>Delivery log</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>ID</th><th>{{ $ctx->label('payer') }} ID</th><th>Activity</th><th>Status</th><th>Last change</th></tr></thead>
        <tbody>
        @forelse($events as $event)
            <tr><td>{{ $event->id }}</td><td>{{ $event->payer_id }}</td><td>{{ $event->direction }} · {{ str_replace('_',' ',$event->kind) }}</td>
                <td>{{ $event->status }} {{ $event->error_code }}</td><td>{{ $event->updated_at }}</td></tr>
        @empty
            <tr><td colspan="5">No activity yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="row">
        @if($events->previousPageUrl())<a href="{{ $events->previousPageUrl() }}">Newer</a>@endif
        @if($events->nextPageUrl())<a href="{{ $events->nextPageUrl() }}">Older</a>@endif
    </div>
</section>
<section class="card">
    <h2>Manual follow-up</h2>
    <p>These contacts opted out. Use a different agreed channel.</p>
    @forelse($manual as $payer)
        <p>#{{ $payer->id }} · {{ $payer->name }} <span class="muted">Stopped {{ $payer->opt_out_at }}</span></p>
    @empty
        <p class="muted">No opt-outs recorded.</p>
    @endforelse
    <div class="row">
        @if($manual->previousPageUrl())<a href="{{ $manual->previousPageUrl() }}">Previous</a>@endif
        @if($manual->nextPageUrl())<a href="{{ $manual->nextPageUrl() }}">Next</a>@endif
    </div>
</section>
@endsection
