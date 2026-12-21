{{-- Push-Text (ntfy, Postfach): bewusst ohne URL der Anfrage und ohne Details – sie können Personenbezug haben. --}}
{!! $kennzeichen !!}{!! $alert->vorfall->titel !!}

Projekt: {!! $alert->projekt !!}
Umgebung: {!! $alert->umgebung !!}
Quelle: {!! $alert->vorfall->quelle->label() !!}
Fingerabdruck: {!! $alert->vorfall->fingerabdruck->wert !!}
Zeitpunkt: {!! $alert->zeitpunkt->format('d.m.Y H:i:s') !!}
@if ($alert->vorfall->ort)
Ort: {!! $alert->vorfall->ort !!}
@endif
@if ($mitFehlertext && $alert->vorfall->fehlertext)
Fehlertext: {!! $alert->vorfall->fehlertext !!}
@endif
@if ($alert->wiederholungen > 0)
{!! $alert->wiederholungen !!}× seit letzter Meldung
@endif
@if ($alert->freigabeLink !== '')

Freigabe: {!! $alert->freigabeLink !!}
@endif
