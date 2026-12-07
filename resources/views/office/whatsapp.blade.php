<section><h2>Family WhatsApp</h2>
@if($wa?->verified_at)<p>Connected to the number ending in {{ substr($wa->phone,-4) }}.</p>
<form method="post" action="/family/whatsapp">@csrf @method('DELETE')<button>Disconnect WhatsApp</button></form>
@elseif(count($family))
<form method="post" action="/family/whatsapp">@csrf
<label>Registered number<select name="phone">@foreach($family->pluck('parent_phone')->unique() as $phone)<option value="{{ $phone }}">{{ $phone }}</option>@endforeach</select></label>
<label><input style="width:auto;display:inline" type="checkbox" name="consent" value="1" required> Send school fee reminders and notices to this number.</label>
<button>Get WhatsApp connection code</button></form>
@if(session('wa_code'))<p>Within 15 minutes, send <strong>{{ session('wa_code') }}</strong> to the school on WhatsApp
@if(config('whatsapp.display_number')) · <a href="https://wa.me/{{ preg_replace('/\D/','',config('whatsapp.display_number')) }}?text={{ rawurlencode(session('wa_code')) }}">Open WhatsApp with the code</a>@endif</p>@endif
@endif</section>
