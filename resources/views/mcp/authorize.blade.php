<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Authorize access · FeeSync</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 1rem; background: #f3f7f5; color: #113729; font: 1rem/1.5 system-ui, sans-serif; }
        main { max-width: 32rem; margin: 7vh auto; padding: 1.75rem; background: white; border: 1px solid #c8d8ce; border-radius: 1rem; overflow-wrap: anywhere; }
        h1 { margin: .6rem 0; font-size: 1.5rem; line-height: 1.25; }
        h2 { margin: 1rem 0 .25rem; font-size: 1rem; }
        ul { margin: .25rem 0; padding-inline-start: 1.5rem; }
        .actions { display: flex; gap: .75rem; flex-wrap: wrap; margin-top: 1.5rem; }
        button { padding: .65rem 1.15rem; border: 1px solid #174e3a; border-radius: .4rem; color: #174e3a; background: white; font: inherit; cursor: pointer; }
        .approve { background: #174e3a; color: white; }
        button:focus-visible { outline: 3px solid #296fbe; outline-offset: 3px; }
    </style>
</head>
<body>
<main>
    <strong>FeeSync</strong>
    <h1>Authorize {{ $client->name }}?</h1>
    <p>Signed in as <strong>{{ $user->email }}</strong>.</p>
    <p>This app can view invoices for your linked children, check your school inbox, mark messages as read and submit payment claims on your behalf.</p>
    @if (count($scopes))
        <h2>Requested permissions</h2>
        <ul>
            @foreach ($scopes as $scope)
                <li>{{ $scope->description }}</li>
            @endforeach
        </ul>
    @endif
    @php($redirectUri = $request->query('redirect_uri', $client->redirect_uris[0] ?? null))
    @if ($redirectUri)
        <p>After your choice, you’ll return to <strong>{{ $redirectUri }}</strong>.</p>
    @endif
    <div class="actions">
        <form method="post" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="{{ $request->query('state') }}">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit">Cancel</button>
        </form>
        <form method="post" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="state" value="{{ $request->query('state') }}">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="approve">Authorize</button>
        </form>
    </div>
</main>
</body>
</html>
