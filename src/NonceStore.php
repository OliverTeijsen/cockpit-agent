<?php

namespace Oha\CockpitAgent;

/**
 * Onthoudt gebruikte nonces op schijf, zodat een onderschept verzoek geen tweede keer werkt.
 * Geen database of cache nodig, dus ook bruikbaar op shared hosting.
 */
final class NonceStore
{
    // Langer dan het tijdvenster van de handtekening, anders kan een oude nonce terugkomen.
    private const TTL = Signature::MAX_SKEW * 2 + 60;

    public function __construct(private string $directory)
    {
    }

    /**
     * Geeft true terug als de nonce nieuw is en registreert hem meteen (atomair).
     */
    public function claim(string $nonce, ?int $now = null): bool
    {
        if (! Signature::validNonce($nonce)) {
            return false;
        }

        if (! is_dir($this->directory) && ! @mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            // Kunnen we niets onthouden, dan weigeren we liever dan replay toe te laten.
            return false;
        }

        $now ??= time();
        $this->prune($now);

        // Modus "x" faalt als het bestand al bestaat: twee gelijke verzoeken tegelijk kunnen niet allebei slagen.
        $handle = @fopen($this->directory.'/'.$nonce, 'x');

        if (! $handle) {
            return false;
        }

        fwrite($handle, (string) $now);
        fclose($handle);

        return true;
    }

    private function prune(int $now): void
    {
        // Niet bij elk verzoek de hele map doorlopen.
        if (random_int(1, 20) !== 1) {
            return;
        }

        foreach (glob($this->directory.'/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $now - self::TTL) {
                @unlink($file);
            }
        }
    }
}
