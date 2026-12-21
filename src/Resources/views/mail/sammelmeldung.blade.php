{{-- 404-Sammelmail: alle Werte escaped, Referer ohne Query-String, Quellen als „IP · User-Agent“. --}}
@php($bericht = $alert->sammelbericht)
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #1f2937; line-height: 1.5;">
    <h2 style="margin: 0 0 12px;">{{ $alert->vorfall->titel }}</h2>
    <p>Projekt: {{ $alert->projekt }}</p>
    <p>Umgebung: {{ $alert->umgebung }}</p>
    <p>Quelle: {{ $alert->vorfall->quelle->label() }}</p>
    <p>Tag: {{ $bericht->tag->format('d.m.Y') }} – {{ $bericht->pfade }} Pfade, {{ $bericht->aufrufe }} Aufrufe</p>
    @foreach (['Eigene tote Links' => $bericht->eigene, 'Weitere 404' => $bericht->weitere] as $ueberschrift => $pfade)
        <h3 style="margin: 16px 0 8px;">{{ $ueberschrift }}</h3>
        @if ($pfade === [])
            <p>keine</p>
        @else
            <ul style="padding-left: 18px;">
                @foreach ($pfade as $eintrag)
                    <li style="margin-bottom: 8px;">
                        <strong>{{ $eintrag->pfad }}</strong> – {{ $eintrag->aufrufe }}× <br>
                        Referer: @foreach ($eintrag->referer as $referer){{ $loop->first ? '' : ', ' }}{{ $referer ?? 'kein Referer' }}@endforeach <br>
                        Quellen: @foreach ($eintrag->quellen as $quelle){{ $loop->first ? '' : ' | ' }}{{ $quelle }}@endforeach
                    </li>
                @endforeach
            </ul>
        @endif
    @endforeach
    @if ($bericht->restPfade > 0 || $bericht->restAufrufe > 0)
        <p>… und {{ $bericht->restPfade }} weitere Pfade ({{ $bericht->restAufrufe }} Aufrufe)</p>
    @endif
</div>
