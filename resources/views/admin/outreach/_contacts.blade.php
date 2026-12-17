{{-- People to reach on LinkedIn (directors, 17 Dec 2026). The Command Centre finds
     them and drafts everything; a PERSON opens LinkedIn and sends — LinkedIn
     restricts accounts that are searched or messaged by software. --}}
<div class="card" id="linkedin-people">
    <h2 style="margin:0 0 4px">👥 People to reach on LinkedIn</h2>
    <p class="muted" style="font-size:13px;margin:0 0 10px">Find who books travel here, then connect on LinkedIn with the note below. Everything opens in your own LinkedIn — nothing is sent from the Command Centre.</p>

    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
        @if($chOn)
            <form method="POST" action="{{ route('outreach.companies-house', $p) }}" style="margin:0">@csrf
                <button class="btn btn-primary" style="padding:7px 14px;font-size:13px">🏛 {{ $p->companies_house_number ? 'Refresh' : 'Find' }} directors on Companies House</button>
            </form>
            @if($p->companies_house_number)
                <a href="https://find-and-update.company-information.service.gov.uk/company/{{ $p->companies_house_number }}/officers" target="_blank" rel="noopener" class="muted" style="font-size:12px">Companies House {{ $p->companies_house_number }} ↗</a>
            @endif
        @else
            <span class="muted" style="font-size:13px">Add the free Companies House key in <a href="{{ route('settings.index') }}#companies-house">Settings</a> to find directors automatically.</span>
        @endif
    </div>

    @if(session('ch_matches'))
        <div style="border:1px solid var(--line);border-radius:10px;padding:8px 12px;margin-bottom:10px">
            <div style="font-weight:700;font-size:13px;margin-bottom:6px">Which company is it?</div>
            @foreach(session('ch_matches') as $m)
                <form method="POST" action="{{ route('outreach.companies-house', $p) }}" style="margin:0 0 6px">@csrf
                    <input type="hidden" name="number" value="{{ $m['number'] }}">
                    <button class="btn btn-ghost" style="padding:5px 10px;font-size:12px;text-align:left">{{ $m['name'] }} · {{ $m['number'] }} · {{ $m['status'] }}<br><span class="muted">{{ $m['address'] }}</span></button>
                </form>
            @endforeach
        </div>
    @endif

    <div style="font-size:12px;font-weight:700;color:#777;margin:4px 0 6px">SEARCH LINKEDIN BY ROLE</div>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px">
        @foreach($li->roleSearches($p) as $role => $url)
            <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-ghost" style="padding:4px 10px;font-size:12px">🔎 {{ $role }}</a>
        @endforeach
    </div>

    @foreach($p->contacts as $c)
        <div style="border:1px solid var(--line);border-radius:10px;padding:10px 12px;margin-bottom:10px">
            <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;align-items:baseline">
                <div><strong>{{ $c->name }}</strong> <span class="muted" style="font-size:12px">· {{ $c->role ?: 'role unknown' }}{{ $c->source === 'companies_house' ? ' · Companies House' : '' }}</span></div>
                <span class="badge" style="font-size:12px">{{ $c->statusLabel() }}</span>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin:8px 0">
                @if($c->linkedin_url)
                    <a href="{{ $c->linkedin_url }}" target="_blank" rel="noopener" class="btn btn-primary" style="padding:4px 10px;font-size:12px">in Open profile</a>
                @else
                    <a href="{{ $li->personSearchUrl($c) }}" target="_blank" rel="noopener" class="btn btn-primary" style="padding:4px 10px;font-size:12px">🔎 Find {{ $c->firstName() }} on LinkedIn</a>
                @endif
            </div>
            <div class="muted" style="font-size:12px">Connection note ({{ mb_strlen($li->connectionNote($c)) }}/{{ \App\Services\Outreach\LinkedInOutreach::NOTE_LIMIT }} characters)</div>
            <pre class="ox-email" id="li-note-{{ $c->id }}" style="white-space:pre-wrap;margin:4px 0">{{ $li->connectionNote($c) }}</pre>
            <button type="button" class="btn btn-ghost" style="padding:3px 10px;font-size:12px" data-copy="li-note-{{ $c->id }}">⧉ Copy note</button>
            <details style="margin-top:8px"><summary class="muted" style="font-size:12px;cursor:pointer">Message to send once they accept</summary>
                <pre class="ox-email" id="li-msg-{{ $c->id }}" style="white-space:pre-wrap;margin:6px 0">{{ $li->followUpMessage($c) }}</pre>
                <button type="button" class="btn btn-ghost" style="padding:3px 10px;font-size:12px" data-copy="li-msg-{{ $c->id }}">⧉ Copy message</button>
            </details>
            <form method="POST" action="{{ route('outreach.contacts.update', $c) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:8px">@csrf @method('PUT')
                <input type="url" name="linkedin_url" value="{{ $c->linkedin_url }}" placeholder="Paste their LinkedIn profile link" style="flex:1 1 220px;min-width:0;font-size:13px">
                <select name="status" style="font-size:13px">
                    @foreach(\App\Models\ProspectContact::STATUSES as $k => $label)
                        <option value="{{ $k }}" @selected($c->status === $k)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn btn-dark" style="padding:5px 12px;font-size:12px">Save</button>
            </form>
        </div>
    @endforeach

    <form method="POST" action="{{ route('outreach.contacts.store', $p) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">@csrf
        <input name="name" placeholder="Add a person (e.g. the MD's PA)" required style="flex:1 1 160px;min-width:0;font-size:13px">
        <input name="role" placeholder="Role" style="flex:1 1 120px;min-width:0;font-size:13px">
        <input type="url" name="linkedin_url" placeholder="LinkedIn link (optional)" style="flex:1 1 180px;min-width:0;font-size:13px">
        <button class="btn btn-ghost" style="padding:5px 12px;font-size:12px">+ Add</button>
    </form>
</div>
