{{-- Sidebar: generated from config/menu.php by ShellComposer; entries the user cannot View are already removed. --}}
<aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <a class="brand" href="{{ route('dashboard') }}" aria-label="{{ $shellCompany }} dashboard">
        <span class="brand-mark">
            @if ($shellLogo !== '')
                <img alt="" src="{{ asset('storage/'.$shellLogo) }}">
            @else
                <x-icon name="globe-plane" />
            @endif
        </span>
        <span class="brand-name">{{ $shellCompany }}<small>Journeys, in motion.</small></span>
    </a>

    <button type="button" class="sidebar-collapse icon-button" data-action="toggle-sidebar" aria-label="Collapse sidebar" aria-expanded="true">
        <x-icon name="chevron-right" />
    </button>

    <nav class="navigation">
        @foreach ($shellMenu as $group)
            <section class="nav-group" aria-label="{{ $group['group'] ?? 'Home' }}">
                @if ($group['group'])
                    <div class="nav-group-label"><span>{{ $group['group'] }}</span></div>
                @endif
                <ul>
                    @foreach ($group['items'] as $item)
                        @php($panel = 'nav-'.\Illuminate\Support\Str::slug($item['label']))
                        <li>
                            @if ($item['children'] === [])
                                <a @class(['nav-link', 'active' => $item['active']]) href="{{ $item['url'] }}" title="{{ $item['label'] }}" @if ($item['active']) aria-current="page" @endif>
                                    <x-icon :name="$item['icon']" />
                                    <span class="nav-label">{{ $item['label'] }}</span>
                                </a>
                            @elseif (! empty($item['flat']))
                                {{-- Inquiries and Booking: no dropdown. The sub-links are always visible. --}}
                                <a @class(['nav-link', 'nav-parent-link', 'active' => $item['active'] && ! collect($item['children'])->contains('active', true)]) href="{{ $item['url'] }}" title="{{ $item['label'] }}">
                                    <x-icon :name="$item['icon']" />
                                    <span class="nav-label">{{ $item['label'] }}</span>
                                    @if (collect($item['children'])->contains('badge', 'reminders'))
                                        <span class="count-badge pulse-soft" data-reminder-count data-pulse @if ($shellReminders < 1) hidden @endif>{{ $shellReminders }}</span>
                                    @endif
                                </a>
                                <ul class="nav-children is-flat" id="{{ $panel }}">
                                    @foreach ($item['children'] as $child)
                                        <li>
                                            <a @class(['nav-link', 'nav-child', 'active' => $child['active']]) href="{{ $child['url'] }}" @if ($child['active']) aria-current="page" @endif>
                                                <span>{{ $child['label'] }}</span>
                                                @if (($child['badge'] ?? null) === 'reminders')
                                                    <span class="count-badge pulse-soft" data-reminder-count data-pulse aria-label="Flights in the next days" @if ($shellReminders < 1) hidden @endif>{{ $shellReminders }}</span>
                                                @endif
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <button type="button" @class(['nav-link', 'nav-parent', 'open' => $item['active']]) data-nav-toggle aria-expanded="{{ $item['active'] ? 'true' : 'false' }}" aria-controls="{{ $panel }}" title="{{ $item['label'] }}">
                                    <x-icon :name="$item['icon']" />
                                    <span class="nav-label">{{ $item['label'] }}</span>
                                    <x-icon name="chevron-down" class="nav-chevron" />
                                </button>
                                <ul class="nav-children" id="{{ $panel }}" @if (! $item['active']) hidden @endif>
                                    @foreach ($item['children'] as $child)
                                        <li>
                                            <a @class(['nav-link', 'nav-child', 'active' => $child['active']]) href="{{ $child['url'] }}" @if ($child['active']) aria-current="page" @endif>
                                                <span>{{ $child['label'] }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </nav>
</aside>
