{{-- What the server needs for timed reminders and customer e-mail, with a way to test it. --}}
<x-card title="System check" subtitle="Reminders need a cron job on the server; e-mail needs the mail account." id="system-check">
    <dl class="c-details">
        <div>
            <dt>Automatic reminders (cron job)</dt>
            <dd><div class="row" style="justify-content:flex-start;flex-wrap:wrap;gap:8px">
                <x-badge :status="$system['cronRunning'] ? 'success' : 'danger'">{{ $system['cronRunning'] ? 'Running' : 'Not running' }}</x-badge>
                <span class="muted">{{ $system['cronLastRun'] ? 'Last run '.$system['cronLastRun']->diffForHumans() : 'It has never run.' }}</span>
            </div></dd>
        </div>
        <div>
            <dt>Discord #follow-ups</dt>
            <dd><div class="row" style="justify-content:flex-start;flex-wrap:wrap;gap:8px"><x-badge :status="$system['followUpChannel'] ? 'success' : 'danger'">{{ $system['followUpChannel'] ? 'Connected' : 'Webhook missing' }}</x-badge></div></dd>
        </div>
        <div>
            <dt>Discord #due-date</dt>
            <dd><div class="row" style="justify-content:flex-start;flex-wrap:wrap;gap:8px"><x-badge :status="$system['dueDateChannel'] ? 'success' : 'danger'">{{ $system['dueDateChannel'] ? 'Connected' : 'Webhook missing' }}</x-badge></div></dd>
        </div>
        <div>
            <dt>E-mail</dt>
            <dd><div class="row" style="justify-content:flex-start;flex-wrap:wrap;gap:8px">
                @if ($system['mailer'] === 'log')
                    <x-badge status="danger">Switched off (MAIL_MAILER=log)</x-badge>
                @else
                    <x-badge status="success">{{ strtoupper($system['mailer']) }}</x-badge> <span class="muted">{{ $system['mailAccount'] }}</span>
                @endif
            </div></dd>
        </div>
    </dl>

    @unless ($system['cronRunning'])
        <div class="alert alert-info mt">
            <x-icon name="info" />
            <span>Add this cron job on the hosting, to run every minute:
                <code style="word-break:break-all">wget -q -O /dev/null "{{ url('api/cron/run') }}?key=YOUR_CRON_KEY"</code>
                @unless ($system['cronKeySet'])
                    <br><strong>CRON_KEY is empty in the server's .env file: set it first.</strong>
                @endunless
            </span>
        </div>
    @endunless

    @perm('setting', 'update')
        <form method="POST" action="{{ route('admin.settings.mail-test') }}" class="c-form">
            @csrf
            <div class="c-form-grid">
                <x-form.input name="email" type="email" label="Send a test e-mail to" :value="auth()->user()->email" :required="true" />
            </div>
            <div class="c-form-footer">
                <span>The result, or the mail server's reason, is shown at once.</span>
                <x-button type="submit" variant="secondary" icon="mail">Send test e-mail</x-button>
            </div>
        </form>
    @endperm
</x-card>
