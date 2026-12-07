<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · FeeSync</title>
    <style>
        * { box-sizing: border-box } body { margin: 0; font: 1rem/1.5 system-ui,sans-serif; color:#193b33; background:#f3f6f4 }
        header { background:#174c3b; color:white; padding:.8rem max(1rem,calc((100vw - 54rem)/2)); display:flex; gap:1rem; align-items:center; justify-content:space-between }
        header b {font-size:1.3rem} header form {margin:0} header button {background:white;color:#174c3b;padding:.35rem .8rem}
        main {max-width:56rem; margin:2rem auto;padding:0 1rem} section,article {background:white;border:1px solid #d0ddd5;padding:1.25rem;border-radius:.7rem;margin:.85rem 0}
        h1,h2,h3 {line-height:1.22;margin:.2rem 0 .75rem} h1 {font-size:1.8rem} h2 {font-size:1.25rem} h3 {font-size:1.1rem}
        p {margin:.5rem 0} label {display:block;font-weight:600;margin:.8rem 0} input,textarea,select,button {font:inherit}
        input,textarea,select {display:block;padding:.5rem;width:100%;max-width:32rem;border:1px solid #738d80;border-radius:.3rem}
        button {padding:.55rem 1rem;border:1px solid #174c3b;background:#174c3b;color:white;border-radius:.35rem;cursor:pointer}
        a,summary {color:#125740} summary {cursor:pointer;font-weight:600} .qr {width:10rem;max-width:100%;height:auto} .lines {white-space:pre-line;overflow-wrap:anywhere}
        .status,.error {padding:.8rem;border-left:4px solid #26704d;background:white}.error {border-color:#a32626;color:#862020}
        button.secondary {background:white;color:#174c3b} button:disabled {opacity:.6;cursor:default}
        .case-note {border-left:4px solid #327257;padding:.65rem .9rem;margin:.8rem 0;background:#f1f7f4} [id^="question-"] {scroll-margin:1rem} details {margin:.65rem 0}
        .meta {color:#47675b} .signin {max-width:26rem;margin:8vh auto} :focus-visible {outline:3px solid #2179b8;outline-offset:2px}
    </style>
</head>
<body>
<header><b>FeeSync AI Agent</b>@auth<form action="/logout" method="post">@csrf<button>Sign out</button></form>@endauth</header>
<main>
@if(session('status'))<p role="status" class="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@yield('content')
</main></body></html>
