<label>Organization<input name="organization" required value="{{ old('organization') }}"></label>
<label>Type<select name="type">@foreach(\App\Platform\Org::PRESETS as $type=>$labels)<option @selected(old('type')===$type) value="{{ $type }}">{{ ucfirst($type) }}</option>@endforeach</select></label>
<label>Administrator name<input name="name" required value="{{ old('name') }}"></label>
<label>Email<input name="email" type="email" required value="{{ old('email') }}"></label>
<label>Password · 14 or more characters<input name="password" autocomplete="new-password" type="password" required minlength="14" maxlength="72"></label>
