<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Application;

use Psr\Log\LoggerInterface;

/** Log des Pakets. Wirft nie: Ein gestörtes Log darf weder eine Meldung kosten noch die Anfrage stören. */
interface Protokoll extends LoggerInterface {}
