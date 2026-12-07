@extends('family.layout')
@section('title', !empty($staff) ? 'School staff sign-in' : 'Parent sign-in')
@section('content')
<section class="signin">
<h1>{{ !empty($staff) ? 'School staff sign-in' : 'Parent sign-in' }}</h1>
<p>{{ !empty($staff) ? 'Manage payment instructions and parent notifications.' : 'Use the account linked to your child by the school.' }}</p>
<form method="post" action="{{ !empty($staff) ? '/school/login' : '/login' }}">
    @csrf
    <label>Email<input name="email" type="email" autocomplete="username" value="{{ old('email') }}" required></label>
    <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
    <button>Sign in</button>
</form>
</section>
@endsection
