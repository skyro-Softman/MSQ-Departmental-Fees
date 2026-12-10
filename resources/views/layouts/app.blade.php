<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Departmental Fee Payment Portal')</title>
    <style>
        /* Colours sampled from the SRS mock-ups (section 7). */
        :root {
            --navy: #1f3a5f; --teal: #0f766e; --green: #15803d; --green-bg: #dcfce7;
            --amber: #b45309; --amber-bg: #fef3c7; --red: #b91c1c; --red-bg: #fee2e2;
            --ink: #1f2937; --muted: #6b7280; --line: #c9d6e6; --card: #f5f7fa; --soft: #eaf0f7; --rule: #d1d5db;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font: 15px/1.5 "Segoe UI", system-ui, -apple-system, Roboto, sans-serif; color: var(--ink); background: #e9eef4; }
        a { color: var(--teal); }
        h1 { font-size: 1.25rem; margin: .25rem 0 1rem; color: var(--navy); }
        h2 { font-size: 1.05rem; margin: 1.4rem 0 .5rem; color: var(--teal); }
        .muted { color: var(--muted); font-size: .88rem; }
        .center { text-align: center; }
        .strong { font-weight: 700; }

        /* controls */
        label { display: block; font-size: .82rem; color: var(--muted); margin: .8rem 0 .25rem; }
        input, select, textarea { width: 100%; padding: .55rem .7rem; font: inherit; color: var(--ink); background: #fff; border: 1px solid var(--rule); border-radius: 8px; }
        input:focus-visible, select:focus-visible, button:focus-visible, a:focus-visible, textarea:focus-visible { outline: 2px solid var(--teal); outline-offset: 2px; }
        button, .btn { display: inline-block; padding: .55rem 1rem; font: inherit; font-weight: 700; color: #fff; background: var(--navy); border: 1.5px solid var(--navy); border-radius: 8px; cursor: pointer; text-decoration: none; text-align: center; }
        .btn.secondary { color: var(--navy); background: #fff; }
        .btn.green { background: var(--green); border-color: var(--green); }
        .btn.small, button.small { padding: .3rem .8rem; font-size: .82rem; }
        button.full, .btn.full { display: block; width: 100%; margin-top: 1rem; }
        button.link { padding: 0; background: none; border: 0; color: var(--teal); font-weight: 400; text-decoration: underline; }
        .flash { padding: .65rem .9rem; margin: 0 0 1rem; background: var(--green-bg); color: var(--green); border-radius: 8px; font-size: .92rem; }
        .flash.err { background: var(--red-bg); color: var(--red); }
        .error { color: var(--red); font-size: .85rem; margin: .25rem 0 0; }

        /* cards, badges, tables */
        .card { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 1rem; margin-bottom: 1rem; }
        .stats { display: flex; flex-wrap: wrap; gap: 1rem; }
        .stats .card { flex: 1 1 11rem; margin: 0; background: var(--card); display: flex; flex-direction: column-reverse; justify-content: flex-end; font-size: .85rem; color: var(--muted); }
        .stats strong { display: block; font-size: 1.5rem; color: var(--navy); }
        .fee { display: flex; justify-content: space-between; align-items: center; gap: 1rem; }
        .badge { display: inline-block; font-size: .7rem; font-weight: 800; letter-spacing: .03em; text-transform: uppercase; padding: .15rem .6rem; border-radius: 999px; }
        .badge.paid, .pill-ok { background: var(--green-bg); color: var(--green); }
        .badge.unpaid { background: var(--amber-bg); color: var(--amber); }
        .badge.pending { background: var(--soft); color: var(--navy); }
        .pill-ok, .pill-bad { display: inline-block; font-size: .8rem; font-weight: 700; padding: .15rem .9rem; border-radius: 999px; }
        .pill-bad { background: var(--red-bg); color: var(--red); }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: .88rem; }
        thead th { background: var(--navy); color: #fff; font-weight: 700; text-align: left; white-space: nowrap; padding: .5rem .7rem; }
        td { padding: .5rem .7rem; vertical-align: top; border-bottom: 1px solid #eef1f5; }
        tbody tr:nth-child(even) { background: var(--card); }
        .row-bad, tbody tr.row-bad:nth-child(even) { background: var(--red-bg); }
        .row-bad td { color: var(--ink); }
        .toolbar { display: flex; flex-wrap: wrap; gap: .5rem; align-items: end; margin-bottom: 1rem; }
        .toolbar > * { flex: 1 1 9rem; } .toolbar button, .toolbar .btn { flex: 0 0 auto; }
        .pager { display: flex; justify-content: space-between; margin-top: 1rem; }
        .dropzone { border: 2px dashed var(--line); border-radius: 10px; padding: 1.1rem; text-align: center; margin-bottom: 1rem; }
        .dropzone input { width: auto; max-width: 100%; border: 0; }

        /* charts and meters (admin dashboard) */
        .chart-bar { fill: var(--navy); }
        .chart-grid { stroke: var(--rule); stroke-width: 1; }
        .chart-text { fill: var(--muted); font-size: 12px; }
        .meter { height: .6rem; background: var(--soft); border-radius: 999px; overflow: hidden; margin-top: .5rem; }
        .meter > span { display: block; height: 100%; background: var(--green); }
        .hbar { height: 1.1rem; background: var(--navy); border-radius: 3px; min-width: 2px; }

        /* ---- student and public pages: a phone-shaped column, as in Figure 9 ---- */
        .phone { max-width: 26rem; margin: 1.2rem auto; background: #fff; border: 2px solid var(--ink); border-radius: 26px; overflow: hidden; min-height: 38rem; display: flex; flex-direction: column; }
        .phone-body { padding: 1.2rem 1.1rem; flex: 1; }
        .phone-foot { margin: 0; padding: .5rem 1rem .9rem; text-align: center; font-size: .8rem; }
        .hero { background: var(--navy); color: #fff; padding: 1.2rem 1.1rem 1.4rem; }
        .hero-top { display: flex; justify-content: space-between; align-items: baseline; }
        .hello { font-size: 1.2rem; font-weight: 800; }
        .hero-sub { font-size: .82rem; opacity: .85; margin: .15rem 0 .5rem; }
        .session-pill { display: inline-block; background: var(--soft); color: var(--navy); font-size: .78rem; font-weight: 700; padding: .12rem .8rem; border-radius: 999px; }
        .hero button.link { color: #fff; font-size: .8rem; }
        .brand-head { text-align: center; margin: .5rem 0 1rem; }
        .brand-head h1 { margin: .6rem 0 .1rem; font-size: 1.15rem; }
        .logo-circle { width: 3.1rem; height: 3.1rem; border-radius: 50%; background: var(--navy); color: #fff; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; }
        .divider { border-top: 1px solid var(--rule); margin: 1.2rem 0 .8rem; }
        .feecard { border: 1px solid var(--line); border-radius: 12px; padding: .8rem .9rem; margin-bottom: .8rem; }
        .fee-row { display: flex; justify-content: space-between; align-items: center; gap: .6rem; }
        .fee-name { color: var(--navy); }
        .fee-amt { font-weight: 800; color: var(--navy); font-size: 1.05rem; margin: .1rem 0 .5rem; }
        .page-title { padding-bottom: .4rem; border-bottom: 1px solid var(--rule); }
        .sumcard { background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: .8rem .9rem; margin: .8rem 0; }
        .sumcard .row { display: flex; justify-content: space-between; gap: 1rem; padding: .2rem 0; font-size: .9rem; }
        .sumcard .row span:first-child { color: var(--muted); }
        .sumcard hr { border: 0; border-top: 1px solid var(--rule); margin: .6rem 0; }
        .sumcard .total { font-weight: 800; color: var(--navy); font-size: 1rem; }
        .sumcard .total span:first-child { color: var(--navy); }
        .tick { width: 3.6rem; height: 3.6rem; border-radius: 50%; background: var(--green); color: #fff; font-size: 2rem; font-weight: 800; display: flex; align-items: center; justify-content: center; margin: .5rem auto; }
        .tick.bad { background: var(--red); }
        .tabs { display: flex; justify-content: space-around; border-top: 1px solid var(--rule); padding: .6rem 0 .5rem; font-size: .85rem; }
        .tabs a { color: var(--muted); text-decoration: none; }
        .tabs a.active { color: var(--navy); font-weight: 800; }
        .verdict { border-radius: 8px; padding: .8rem; display: flex; align-items: center; gap: .6rem; font-weight: 800; margin-bottom: 1rem; }
        .verdict.ok { background: var(--green-bg); border: 1.5px solid var(--green); color: var(--green); }
        .verdict.bad { background: var(--red-bg); border: 1.5px solid var(--red); color: var(--red); }
        .verdict .tick { width: 1.9rem; height: 1.9rem; font-size: 1.1rem; margin: 0; flex: none; }
        .facts div { padding: .35rem 0; border-bottom: 1px solid var(--rule); }
        .facts small { display: block; color: var(--muted); font-size: .75rem; }
        .facts strong { color: var(--navy); }

        /* ---- admin: navy sidebar, as in Figure 10 ---- */
        .admin-shell { display: flex; min-height: 100vh; background: #fff; }
        .sidebar { width: 13rem; flex: none; background: var(--navy); color: #fff; padding: 1.2rem 0; }
        .side-brand { font-weight: 800; padding: 0 1rem 1rem; line-height: 1.25; }
        .sidebar nav a, .sidebar nav button { display: block; width: 100%; text-align: left; color: #fff; background: none; border: 0; border-radius: 0; font-weight: 400; font-size: .9rem; padding: .55rem 1rem; text-decoration: none; }
        .sidebar nav a.active { background: var(--teal); font-weight: 800; }
        .sidebar nav a:hover, .sidebar nav button:hover { background: rgba(255,255,255,.1); }
        .admin-main { flex: 1; min-width: 0; padding: 1.2rem 1.5rem; }
        .admin-main .narrow { max-width: 34rem; }
        .admin-foot { margin-top: 2rem; font-size: .8rem; }
        @media (max-width: 800px) {
            .admin-shell { display: block; }
            .sidebar { width: auto; padding: .8rem 0 .4rem; }
            .sidebar nav { display: flex; flex-wrap: wrap; }
            .sidebar nav a, .sidebar nav button { width: auto; }
            .admin-main { padding: 1rem; }
        }
        @media (max-width: 520px) {
            body { background: #fff; }
            .phone { margin: 0; border: 0; border-radius: 0; min-height: 100vh; }
        }
    </style>
    @stack('head')
</head>
@php($isAdmin = auth('admin')->check())
<body>
@if ($isAdmin)
    @php($admin = auth('admin')->user())
    <div class="admin-shell">
        <aside class="sidebar">
            <div class="side-brand">Departmental Fee Payment Portal</div>
            <nav>
                <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">Dashboard</a>
                <a href="{{ route('admin.payments.index') }}" class="{{ request()->routeIs('admin.payments.*') ? 'active' : '' }}">Payments</a>
                <a href="{{ route('admin.defaulters.index') }}" class="{{ request()->routeIs('admin.defaulters.*') ? 'active' : '' }}">Defaulters</a>
                @if ($admin->isSuper())
                    <a href="{{ route('admin.students.index') }}" class="{{ request()->routeIs('admin.students.index', 'admin.students.edit', 'admin.students.levels') ? 'active' : '' }}">Students</a>
                    <a href="{{ route('admin.students.import') }}" class="{{ request()->routeIs('admin.students.import*') ? 'active' : '' }}">Import students</a>
                    <a href="{{ route('admin.sessions.index') }}" class="{{ request()->routeIs('admin.sessions.*') ? 'active' : '' }}">Sessions</a>
                    <a href="{{ route('admin.fees.index') }}" class="{{ request()->routeIs('admin.fees.*', 'admin.bodies.*') ? 'active' : '' }}">Fees</a>
                    <a href="{{ route('admin.accounts.index') }}" class="{{ request()->routeIs('admin.accounts.*') ? 'active' : '' }}">Admins</a>
                    <a href="{{ route('admin.exceptions.index') }}" class="{{ request()->routeIs('admin.exceptions.*') ? 'active' : '' }}">Exceptions</a>
                    <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? 'active' : '' }}">Audit log</a>
                @endif
                <a href="{{ route('admin.account') }}" class="{{ request()->routeIs('admin.account*') ? 'active' : '' }}">Account</a>
                <form method="post" action="{{ route('admin.logout') }}">@csrf<button>Log out</button></form>
            </nav>
        </aside>
        <main class="admin-main">
            @if (session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
            @if (session('error'))<div class="flash err" role="alert">{{ session('error') }}</div>@endif
            @php($wide = trim($__env->yieldContent('main_class')) === 'wide')
            <div class="{{ $wide ? '' : 'narrow' }}">
                @yield('content')
            </div>
            <p class="admin-foot muted"><a href="{{ route('privacy') }}">Privacy notice</a></p>
        </main>
    </div>
@else
    <div class="phone">
        @hasSection('hero')
            <div class="hero">@yield('hero')</div>
        @endif
        <div class="phone-body">
            @if (session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
            @if (session('error'))<div class="flash err" role="alert">{{ session('error') }}</div>@endif
            @yield('content')
        </div>
        @if (auth('student')->check())
            <nav class="tabs">
                <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard', 'checkout', 'payment.callback') ? 'active' : '' }}">Home</a>
                <a href="{{ route('receipts.index') }}" class="{{ request()->routeIs('receipts.*') ? 'active' : '' }}">Receipts</a>
                <a href="{{ route('account') }}" class="{{ request()->routeIs('account*') ? 'active' : '' }}">Account</a>
            </nav>
        @endif
        <p class="phone-foot muted"><a href="{{ route('privacy') }}">Privacy notice</a></p>
    </div>
@endif
</body>
</html>
