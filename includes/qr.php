<?php
/**
 * qr.php – QR-Code-Encoder in reinem PHP 8 (keine externen Bibliotheken).
 *
 * Erzeugt QR-Codes im Byte-Modus mit Fehlerkorrekturstufe M, Version 1–10
 * (max. 213 Byte Nutzdaten – genug für otpauth://-URLs der
 * Zwei-Faktor-Einrichtung, typisch ca. 110–160 Zeichen).
 *
 * Öffentliche API:
 *   qr_svg(string $data, int $size = 220): string
 *       Inline-SVG (schwarze Module auf weißem Grund, Ruhezone von
 *       4 Modulen, crispEdges, role="img" mit aria-label).
 *   qr_matrix(string $data): array
 *       Modulmatrix als Liste von Zeilen; jede Zeile ist eine Liste von
 *       0/1-Werten (1 = dunkles Modul), ohne Ruhezone. Vor allem für Tests.
 *
 * Beide Funktionen werfen eine InvalidArgumentException bei leerem
 * String bzw. mehr als 213 Byte.
 *
 * Umsetzung von Grund auf: GF(256)-Arithmetik, Reed-Solomon-Fehlerkorrektur,
 * Block-Interleaving, alle 8 Masken mit Strafpunkt-Bewertung
 * (Lauflängen, 2×2-Blöcke, finderähnliche Muster, Dunkelanteil),
 * Format- und Versionsinformationen.
 */

/**
 * Erzeugt ein Inline-SVG mit dem QR-Code für $data.
 *
 * @param string $data Nutzdaten (z. B. eine otpauth://-URL), 1–213 Byte.
 * @param int    $size Kantenlänge der Ausgabe in Pixeln (inkl. Ruhezone).
 */
function qr_svg(string $data, int $size = 220): string
{
    if ($size < 21) {
        throw new InvalidArgumentException('QR-Code-Größe muss mindestens 21 Pixel betragen.');
    }
    $matrix = qr_matrix($data);
    $modules = count($matrix);
    $quiet = 4; // Ruhezone laut Spezifikation: 4 Module auf jeder Seite
    $total = $modules + 2 * $quiet;

    // Dunkle Module zeilenweise zu Läufen zusammenfassen -> kompaktes <path>.
    $path = '';
    for ($y = 0; $y < $modules; $y++) {
        $x = 0;
        while ($x < $modules) {
            if ($matrix[$y][$x] !== 1) {
                $x++;
                continue;
            }
            $start = $x;
            while ($x < $modules && $matrix[$y][$x] === 1) {
                $x++;
            }
            $len = $x - $start;
            $path .= 'M' . ($start + $quiet) . ' ' . ($y + $quiet)
                . 'h' . $len . 'v1h-' . $len . 'z';
        }
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '"'
        . ' viewBox="0 0 ' . $total . ' ' . $total . '"'
        . ' shape-rendering="crispEdges" role="img" aria-label="QR-Code">'
        . '<rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/>'
        . '<path d="' . $path . '" fill="#000000"/>'
        . '</svg>';
}

/**
 * Erzeugt die Modulmatrix des QR-Codes für $data (ohne Ruhezone).
 *
 * @return array<int, array<int, int>> Zeilen von 0/1-Werten (1 = dunkel).
 */
function qr_matrix(string $data): array
{
    $length = strlen($data);
    if ($length === 0) {
        throw new InvalidArgumentException('QR-Code-Daten dürfen nicht leer sein.');
    }

    $version = qr__choose_version($length);
    $codewords = qr__final_codewords($data, $version);

    // Bitstrom: Codewörter plus Rest-Bits (alle 0) der jeweiligen Version.
    $bits = '';
    foreach ($codewords as $cw) {
        $bits .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
    }
    $bits .= str_repeat('0', qr__remainder_bits($version));

    // Funktionsmuster zeichnen, Daten platzieren, beste Maske wählen.
    [$matrix, $isFunction] = qr__base_matrix($version);
    qr__place_data($matrix, $isFunction, $bits);

    $best = null;
    $bestPenalty = null;
    for ($mask = 0; $mask < 8; $mask++) {
        $candidate = $matrix;
        qr__apply_mask($candidate, $isFunction, $mask);
        qr__draw_format($candidate, $mask);
        $penalty = qr__penalty($candidate);
        if ($bestPenalty === null || $penalty < $bestPenalty) {
            $bestPenalty = $penalty;
            $best = $candidate;
        }
    }
    return $best;
}

/* -------------------------------------------------------------------------
 * Versions- und Blocktabellen (Fehlerkorrekturstufe M, Version 1–10)
 * ---------------------------------------------------------------------- */

/**
 * Blockaufteilung je Version:
 * [EC-Codewörter pro Block, [[Blockanzahl Gruppe 1, Daten-CW pro Block],
 *                             [Blockanzahl Gruppe 2, Daten-CW pro Block]]]
 * Gruppe 2 fehlt, wenn alle Blöcke gleich lang sind.
 */
function qr__block_table(): array
{
    return [
        1  => [10, [[1, 16]]],
        2  => [16, [[1, 28]]],
        3  => [26, [[1, 44]]],
        4  => [18, [[2, 32]]],
        5  => [24, [[2, 43]]],
        6  => [16, [[4, 27]]],
        7  => [18, [[4, 31]]],
        8  => [22, [[2, 38], [2, 39]]],
        9  => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];
}

/** Anzahl der Daten-Codewörter einer Version (Stufe M). */
function qr__data_capacity(int $version): int
{
    [, $groups] = qr__block_table()[$version];
    $sum = 0;
    foreach ($groups as [$count, $perBlock]) {
        $sum += $count * $perBlock;
    }
    return $sum;
}

/** Kleinste Version (1–10), in die $length Byte im Byte-Modus passen. */
function qr__choose_version(int $length): int
{
    for ($version = 1; $version <= 10; $version++) {
        // Modus (4 Bit) + Längenfeld (8 Bit bis V9, 16 Bit ab V10) + Daten.
        $lengthBits = $version <= 9 ? 8 : 16;
        if (4 + $lengthBits + 8 * $length <= 8 * qr__data_capacity($version)) {
            return $version;
        }
    }
    throw new InvalidArgumentException(
        'QR-Code-Daten zu lang: maximal 213 Byte (Version 10, Stufe M), gegeben: ' . $length . ' Byte.'
    );
}

/** Rest-Bits je Version (mit Nullen aufgefüllte Datenpositionen). */
function qr__remainder_bits(int $version): int
{
    return [1 => 0, 2 => 7, 3 => 7, 4 => 7, 5 => 7, 6 => 7, 7 => 0, 8 => 0, 9 => 0, 10 => 0][$version];
}

/** Mittelpunkte der Ausrichtungsmuster je Version. */
function qr__alignment_centers(int $version): array
{
    return [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46],
        10 => [6, 28, 50],
    ][$version];
}

/* -------------------------------------------------------------------------
 * Daten-Codewörter, Reed-Solomon, Interleaving
 * ---------------------------------------------------------------------- */

/** Kodiert die Nutzdaten als Daten-Codewörter (mit Terminator und Padding). */
function qr__data_codewords(string $data, int $version): array
{
    $capacityBits = 8 * qr__data_capacity($version);
    $lengthBits = $version <= 9 ? 8 : 16;

    $bits = '0100'; // Modus-Indikator: Byte-Modus
    $bits .= str_pad(decbin(strlen($data)), $lengthBits, '0', STR_PAD_LEFT);
    for ($i = 0; $i < strlen($data); $i++) {
        $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
    }

    // Terminator (bis zu 4 Nullen), auf Byte-Grenze auffüllen,
    // danach abwechselnd mit den Pad-Bytes 0xEC / 0x11 füllen.
    $bits .= str_repeat('0', min(4, $capacityBits - strlen($bits)));
    while (strlen($bits) % 8 !== 0) {
        $bits .= '0';
    }
    $padBytes = [0xEC, 0x11];
    for ($i = 0; strlen($bits) < $capacityBits; $i++) {
        $bits .= str_pad(decbin($padBytes[$i % 2]), 8, '0', STR_PAD_LEFT);
    }

    $codewords = [];
    foreach (str_split($bits, 8) as $byte) {
        $codewords[] = bindec($byte);
    }
    return $codewords;
}

/**
 * Teilt die Daten in Blöcke, berechnet je Block die EC-Codewörter und
 * verschränkt (interleaved) Daten- und EC-Blöcke zur Endreihenfolge.
 */
function qr__final_codewords(string $data, int $version): array
{
    [$ecPerBlock, $groups] = qr__block_table()[$version];
    $dataCodewords = qr__data_codewords($data, $version);

    $blocks = [];
    $offset = 0;
    foreach ($groups as [$count, $perBlock]) {
        for ($b = 0; $b < $count; $b++) {
            $blockData = array_slice($dataCodewords, $offset, $perBlock);
            $offset += $perBlock;
            $blocks[] = [$blockData, qr__reed_solomon($blockData, $ecPerBlock)];
        }
    }

    $result = [];
    $maxData = max(array_map(static fn(array $b): int => count($b[0]), $blocks));
    for ($i = 0; $i < $maxData; $i++) {
        foreach ($blocks as [$blockData]) {
            if ($i < count($blockData)) {
                $result[] = $blockData[$i];
            }
        }
    }
    for ($i = 0; $i < $ecPerBlock; $i++) {
        foreach ($blocks as [, $blockEc]) {
            $result[] = $blockEc[$i];
        }
    }
    return $result;
}

/** Reed-Solomon-Rest (EC-Codewörter) zu einem Datenblock über GF(256). */
function qr__reed_solomon(array $data, int $ecLength): array
{
    $generator = qr__rs_generator($ecLength); // Koeffizienten, höchster Grad zuerst, [0] = 1
    $remainder = array_fill(0, $ecLength, 0);
    foreach ($data as $byte) {
        $factor = $byte ^ $remainder[0];
        array_shift($remainder);
        $remainder[] = 0;
        if ($factor !== 0) {
            for ($i = 0; $i < $ecLength; $i++) {
                $remainder[$i] ^= qr__gf_mul($generator[$i + 1], $factor);
            }
        }
    }
    return $remainder;
}

/** Generatorpolynom ∏ (x − α^i) für i = 0 … $degree−1 über GF(256). */
function qr__rs_generator(int $degree): array
{
    $poly = [1];
    for ($i = 0; $i < $degree; $i++) {
        $root = qr__gf_pow(2, $i); // α^i mit α = 2
        $next = array_fill(0, count($poly) + 1, 0);
        foreach ($poly as $j => $coef) {
            $next[$j] ^= $coef;                              // · x
            $next[$j + 1] ^= qr__gf_mul($coef, $root);       // · α^i
        }
        $poly = $next;
    }
    return $poly;
}

/** Multiplikation in GF(256) mit Primitivpolynom x^8+x^4+x^3+x^2+1 (0x11D). */
function qr__gf_mul(int $a, int $b): int
{
    $result = 0;
    while ($b !== 0) {
        if ($b & 1) {
            $result ^= $a;
        }
        $a <<= 1;
        if ($a & 0x100) {
            $a ^= 0x11D;
        }
        $b >>= 1;
    }
    return $result;
}

/** Potenz in GF(256) durch wiederholte Multiplikation (kleine Exponenten). */
function qr__gf_pow(int $base, int $exp): int
{
    $result = 1;
    for ($i = 0; $i < $exp; $i++) {
        $result = qr__gf_mul($result, $base);
    }
    return $result;
}

/* -------------------------------------------------------------------------
 * Matrixaufbau: Funktionsmuster, Datenplatzierung, Masken
 * ---------------------------------------------------------------------- */

/**
 * Leere Matrix mit allen Funktionsmustern (Suchmuster, Zeitmuster,
 * Ausrichtungsmuster, Versionsinfo ab V7, reservierte Formatfelder).
 *
 * @return array{0: array, 1: array} [Matrix (0/1/null), Funktionsmodul-Karte]
 */
function qr__base_matrix(int $version): array
{
    $size = 17 + 4 * $version;
    $matrix = array_fill(0, $size, array_fill(0, $size, null));
    $isFunction = array_fill(0, $size, array_fill(0, $size, false));

    $set = static function (int $x, int $y, int $value) use (&$matrix, &$isFunction, $size): void {
        if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
            $matrix[$y][$x] = $value;
            $isFunction[$y][$x] = true;
        }
    };

    // Zeitmuster (Zeile/Spalte 6), abwechselnd dunkel/hell.
    for ($i = 0; $i < $size; $i++) {
        $value = $i % 2 === 0 ? 1 : 0;
        $set($i, 6, $value);
        $set(6, $i, $value);
    }

    // Suchmuster (Finder) inkl. Trennlinie in drei Ecken.
    foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $dist = max(abs($dx), abs($dy)); // Chebyshev-Abstand zur Mitte
                $set($cx + $dx, $cy + $dy, ($dist !== 2 && $dist !== 4) ? 1 : 0);
            }
        }
    }

    // Ausrichtungsmuster (außer an den drei Finder-Ecken).
    $centers = qr__alignment_centers($version);
    $last = count($centers) - 1;
    foreach ($centers as $iy => $cy) {
        foreach ($centers as $ix => $cx) {
            if (($ix === 0 && $iy === 0) || ($ix === $last && $iy === 0) || ($ix === 0 && $iy === $last)) {
                continue;
            }
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $dist = max(abs($dx), abs($dy));
                    $set($cx + $dx, $cy + $dy, $dist !== 1 ? 1 : 0);
                }
            }
        }
    }

    // Versionsinformation (ab Version 7): 6×3-Felder unten links / oben rechts.
    if ($version >= 7) {
        $bits = qr__version_bits($version);
        for ($i = 0; $i < 18; $i++) {
            $value = ($bits >> $i) & 1;
            $set($size - 11 + $i % 3, intdiv($i, 3), $value);
            $set(intdiv($i, 3), $size - 11 + $i % 3, $value);
        }
    }

    // Formatfelder reservieren (Platzhalter-Maske 0; echte Werte kommen
    // nach der Maskenwahl in qr__draw_format). Dunkles Modul inklusive.
    qr__draw_format($matrix, 0);
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            if ($matrix[$y][$x] !== null) {
                $isFunction[$y][$x] = true;
            }
        }
    }

    return [$matrix, $isFunction];
}

/** Platziert den Bitstrom im Zickzack von unten rechts (Spalte 6 übersprungen). */
function qr__place_data(array &$matrix, array $isFunction, string $bits): void
{
    $size = count($matrix);
    $index = 0;
    $length = strlen($bits);
    $upward = true;
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) {
            $right = 5; // vertikales Zeitmuster überspringen
        }
        for ($step = 0; $step < $size; $step++) {
            $y = $upward ? $size - 1 - $step : $step;
            foreach ([$right, $right - 1] as $x) {
                if (!$isFunction[$y][$x]) {
                    $matrix[$y][$x] = $index < $length ? (int) $bits[$index++] : 0;
                }
            }
        }
        $upward = !$upward;
    }
}

/** Wendet eine der 8 Masken auf alle Datenmodule an (XOR). */
function qr__apply_mask(array &$matrix, array $isFunction, int $mask): void
{
    $size = count($matrix);
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            if ($isFunction[$y][$x]) {
                continue;
            }
            $invert = match ($mask) {
                0 => ($x + $y) % 2 === 0,
                1 => $y % 2 === 0,
                2 => $x % 3 === 0,
                3 => ($x + $y) % 3 === 0,
                4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
                5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                7 => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
                default => throw new InvalidArgumentException('Ungültige Maske: ' . $mask),
            };
            if ($invert) {
                $matrix[$y][$x] ^= 1;
            }
        }
    }
}

/**
 * Schreibt die 15 Formatbits (Stufe M + Maskennummer, BCH-geschützt,
 * mit Maske 0x5412 verknüpft) an beide vorgesehenen Stellen
 * und setzt das stets dunkle Modul.
 */
function qr__draw_format(array &$matrix, int $mask): void
{
    $size = count($matrix);
    $data = (0b00 << 3) | $mask; // Stufen-Indikator M = 00
    $remainder = $data;
    for ($i = 0; $i < 10; $i++) {
        $remainder = ($remainder << 1) ^ ((($remainder >> 9) & 1) * 0x537);
    }
    $bits = (($data << 10) | $remainder) ^ 0x5412;
    $bit = static fn(int $i): int => ($bits >> $i) & 1;

    // Erste Kopie rund um das Suchmuster oben links.
    for ($i = 0; $i <= 5; $i++) {
        $matrix[$i][8] = $bit($i);
    }
    $matrix[7][8] = $bit(6);
    $matrix[8][8] = $bit(7);
    $matrix[8][7] = $bit(8);
    for ($i = 9; $i < 15; $i++) {
        $matrix[8][14 - $i] = $bit($i);
    }

    // Zweite Kopie: aufgeteilt auf oben rechts und unten links.
    for ($i = 0; $i < 8; $i++) {
        $matrix[8][$size - 1 - $i] = $bit($i);
    }
    for ($i = 8; $i < 15; $i++) {
        $matrix[$size - 15 + $i][8] = $bit($i);
    }
    $matrix[$size - 8][8] = 1; // dunkles Modul
}

/** 18 Versionsbits (Versionsnummer + BCH-Rest, Generator 0x1F25). */
function qr__version_bits(int $version): int
{
    $remainder = $version;
    for ($i = 0; $i < 12; $i++) {
        $remainder = ($remainder << 1) ^ ((($remainder >> 11) & 1) * 0x1F25);
    }
    return ($version << 12) | $remainder;
}

/* -------------------------------------------------------------------------
 * Strafpunkt-Bewertung zur Maskenwahl (alle vier Regeln der Spezifikation)
 * ---------------------------------------------------------------------- */

function qr__penalty(array $matrix): int
{
    $size = count($matrix);
    $penalty = 0;

    // Zeilen- und Spaltenansichten als 0/1-Zeichenketten.
    $lines = [];
    for ($y = 0; $y < $size; $y++) {
        $lines[] = implode('', $matrix[$y]);
    }
    for ($x = 0; $x < $size; $x++) {
        $column = '';
        for ($y = 0; $y < $size; $y++) {
            $column .= $matrix[$y][$x];
        }
        $lines[] = $column;
    }

    foreach ($lines as $line) {
        // Regel 1: Läufe gleicher Farbe ab Länge 5.
        $runLength = 1;
        for ($i = 1; $i < $size; $i++) {
            if ($line[$i] === $line[$i - 1]) {
                $runLength++;
            } else {
                if ($runLength >= 5) {
                    $penalty += 3 + ($runLength - 5);
                }
                $runLength = 1;
            }
        }
        if ($runLength >= 5) {
            $penalty += 3 + ($runLength - 5);
        }

        // Regel 3: finderähnliches Muster 1011101 mit 4 hellen Modulen
        // davor oder dahinter (Ruhezone am Rand zählt als hell).
        $pos = 0;
        while (($pos = strpos($line, '1011101', $pos)) !== false) {
            $before = substr($line, max(0, $pos - 4), min(4, $pos));
            $after = substr($line, $pos + 7, 4);
            if (!str_contains($before, '1') || !str_contains($after, '1')) {
                $penalty += 40;
            }
            $pos++;
        }
    }

    // Regel 2: gleichfarbige 2×2-Blöcke.
    for ($y = 0; $y < $size - 1; $y++) {
        for ($x = 0; $x < $size - 1; $x++) {
            $value = $matrix[$y][$x];
            if ($matrix[$y][$x + 1] === $value
                && $matrix[$y + 1][$x] === $value
                && $matrix[$y + 1][$x + 1] === $value) {
                $penalty += 3;
            }
        }
    }

    // Regel 4: Abweichung des Dunkelanteils von 50 % (je 5-%-Schritt 10 Punkte).
    $dark = 0;
    foreach ($matrix as $row) {
        $dark += array_sum($row);
    }
    $percent = $dark * 100.0 / ($size * $size);
    $lower = (int) (floor($percent / 5) * 5);
    $upper = (int) (ceil($percent / 5) * 5);
    $penalty += intdiv(min(abs($lower - 50), abs($upper - 50)), 5) * 10;

    return $penalty;
}
