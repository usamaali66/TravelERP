{{-- Top bar: search pill, KPI chips, live clock, notification bell, profile menu. --}}
<header class="topbar">
    <button type="button" class="icon-button mobile-menu" data-action="toggle-sidebar" aria-label="Open menu" aria-expanded="false">
        <x-icon name="menu" />
    </button>

    <div class="header-primary">
        @if ($shellUser->canDo('booking') && Route::has('sales.bookings.index'))
            <form class="search-trigger" role="search" method="GET" action="{{ route('sales.bookings.index') }}" data-no-guard>
                <x-icon name="search" />
                <label class="sr-only" for="global-search">Search bookings</label>
                <input id="global-search" type="search" name="q" value="{{ request()->routeIs('sales.bookings.index') ? request('q') : '' }}" placeholder="Search invoice, customer, phone, PNR, e-ticket…" autocomplete="off">
                <input type="hidden" name="list" value="view">
            </form>
        @else
            <div class="search-trigger" aria-hidden="true">
                <x-icon name="globe-plane" />
                <span>{{ $shellCompany }}</span>
            </div>
        @endif

        @if ($shellChips !== [])
            <div class="header-metrics">
                @foreach ($shellChips as $chip)
                    <a @class(['header-metric', 'is-hot' => $chip['value'] > 0 && $chip['tile'] === 'tile-danger']) href="{{ $chip['url'] }}">
                        <span @class(['icon-tile', $chip['tile'], 'pulse-soft' => $chip['value'] > 0])><x-icon :name="$chip['icon']" /></span>
                        <span>{{ $chip['label'] }}<strong class="split-flap" data-count-to="{{ $chip['value'] }}" @if ($loop->index === 1) data-chip="reminders" @endif>{{ $chip['value'] }}</strong></span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="header-tools">
        <div class="header-clock" data-clock="{{ $companyTimezone ?? company_tz() }}" title="Company time ({{ $companyTimezone ?? company_tz() }})">
            <span class="icon-tile tile-neutral"><x-icon name="clock" /></span>
            <span>
                <span data-clock-date>{{ company_now()->format('d M Y') }}</span>
                <strong aria-live="off"><span class="clock-digit">0</span><span class="clock-digit">0</span>:<span class="clock-digit">0</span><span class="clock-digit">0</span>:<span class="clock-digit">0</span><span class="clock-digit">0</span></strong>
            </span>
        </div>

        <div class="header-menu-wrap">
            <button type="button" class="notification-trigger icon-button bell" data-header-menu="notifications" aria-controls="popover-notifications" aria-expanded="false" aria-label="Notifications">
                <x-icon name="bell" />
                <span class="count-badge" data-unread-count @if ($shellUnread < 1) hidden @endif>{{ $shellUnread }}</span>
            </button>
            <div class="header-popover popover-notifications" id="popover-notifications" hidden>
                <div class="popover-title notification-heading">
                    <span>Notifications</span>
                </div>
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="notification-read-all" @disabled($shellUnread < 1)>Mark all as read</button>
                </form>
                <div class="header-notification-list" data-notification-list>
                    @include('partials.notification-items', ['notifications' => $shellNotifications])
                </div>
                @if ($shellUser->isCreator())
                    <div class="alert-tools" data-alert-tools>
                        <small data-alert-state>Payment alerts</small>
                        <button type="button" class="secondary-button btn-sm" data-alert-enable hidden>Turn on desktop alerts</button>
                        <button type="button" class="secondary-button btn-sm" data-alert-test hidden>Test sound</button>
                    </div>
                @endif
                <a class="popover-footer text-link" href="{{ route('notifications.index') }}">
                    <span>See all notifications</span>
                    <x-icon name="arrow-right" />
                </a>
            </div>
        </div>

        <div class="header-menu-wrap">
            <button type="button" class="profile-button" data-header-menu="profile" aria-controls="popover-profile" aria-expanded="false">
                <span class="avatar">
                    @if ($shellUser->photo_path)
                        <img alt="" src="{{ route('profile.photo', $shellUser) }}">
                    @else
                        {{ $shellUser->initials() }}
                    @endif
                </span>
                <span class="profile-copy">
                    <strong>{{ $shellUser->name }}</strong>
                    <span>{{ $shellUser->role?->name }}</span>
                </span>
                <x-icon name="chevron-down" />
            </button>
            <div class="header-popover" id="popover-profile" role="menu" hidden>
                <div class="popover-profile-summary">
                    <span class="avatar">{{ $shellUser->initials() }}</span>
                    <div>
                        <strong>{{ $shellUser->name }}</strong>
                        <span>{{ $shellUser->email }}</span>
                    </div>
                </div>
                <a role="menuitem" href="{{ route('profile.show') }}"><x-icon name="id" /><span>Profile</span></a>
                <a role="menuitem" href="{{ route('notifications.index') }}"><x-icon name="bell" /><span>Notifications</span></a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" role="menuitem"><x-icon name="logout" /><span>Sign out</span></button>
                </form>
            </div>
        </div>
    </div>
</header>
