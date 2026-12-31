{{-- Plain page with no scripts, so the token in its address reaches no tracker. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Greeting emails - {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; box-sizing: border-box; background: #f4f6fb; color: #334155; font: 15px/1.6 Arial, sans-serif; }
        main { width: 100%; max-width: 440px; padding: 32px 24px; box-sizing: border-box; background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; text-align: center; }
        img { max-width: 200px; height: auto; }
        h1 { margin: 16px 0 8px; font-size: 20px; color: #0f172a; }
        button { margin-top: 12px; padding: 12px 24px; border: 0; border-radius: 10px; background: #c2410c; color: #fff; font: bold 15px Arial, sans-serif; cursor: pointer; }
        button.quiet { background: #e2e8f0; color: #0f172a; }
        small { display: block; margin-top: 20px; color: #64748b; }
    </style>
</head>
<body>
<main>
    @if ($logo = \App\Support\Branding::logoUrl())
        <img src="{{ $logo }}" alt="{{ config('app.name') }}">
    @endif
    @if ($out)
        <h1>You are unsubscribed</h1>
        <p>We will not send greeting emails to {{ $client->email }} any more.</p>
    @else
        <h1>Stop greeting emails?</h1>
        <p>{{ $client->email }} gets our greetings on days like New Year and Eid.</p>
    @endif
    <form method="post">
        <input type="hidden" name="subscribe" value="{{ $out ? 1 : 0 }}">
        <button type="submit" @class(['quiet' => $out])>{{ $out ? 'Subscribe again' : 'Unsubscribe' }}</button>
    </form>
    <small>Invoices, renewal reminders and support replies are not affected.</small>
</main>
</body>
</html>
