@extends('family.layout')
@section('title','Set parent password')
@section('content')<section class="signin"><h1>Set your parent password</h1>
<form method="post">@csrf<label>New password (at least 14 characters)<input type="password" autocomplete="new-password" name="password" required minlength="14"></label>
<label>Confirm password<input type="password" autocomplete="new-password" name="password_confirmation" required></label>
<button>Save password</button></form></section>@endsection
