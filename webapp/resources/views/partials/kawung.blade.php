{{-- Kawung batik as a gland pattern: ordered on the left, losing its structure to the right, as Gleason patterns 3 to 5 do. --}}
@php
    $seed = 7;
    $rnd = function () use (&$seed) { $seed = ($seed * 16807) % 2147483647; return $seed / 2147483647 - 0.5; };
    $cols = 16; $rows = 9; $c = 80;
@endphp
<svg class="kawung" viewBox="0 0 {{ $cols * $c }} {{ $rows * $c }}" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
@for ($y = 0; $y < $rows; $y++)@for ($x = 0; $x < $cols; $x++)
@php
    $k = max(0, ($x - 4) / ($cols - 5)); $k = $k * $k;
    $cx = $x * $c + $c / 2 + $rnd() * 46 * $k; $cy = $y * $c + $c / 2 + $rnd() * 46 * $k;
    $fill = $k > 0.28 + $rnd() * 0.5 ? '#ff86ab' : '#a9d8ff';
@endphp
<g transform="translate({{ round($cx, 1) }} {{ round($cy, 1) }}) rotate({{ round(45 + $rnd() * 150 * $k, 1) }})" fill="{{ $fill }}">
@foreach ([0, 90, 180, 270] as $a)
@continue($k > 0.45 && $rnd() > 0.5 - $k * 0.45)
<ellipse cx="{{ round(27 - 9 * $k + $rnd() * 14 * $k, 1) }}" rx="{{ round(23 - 7 * $k + $rnd() * 12 * $k, 1) }}" ry="{{ round(13 - 1 * $k + $rnd() * 9 * $k, 1) }}" transform="rotate({{ $a }})"/>
@endforeach
@if ($k < 0.6)<circle r="3.5"/>@endif
@foreach ([0, 90, 180, 270] as $a)
@continue($k > 0.45)
<ellipse cx="29" rx="{{ round(9 - 5 * $k, 1) }}" ry="2.2" fill="#1f3fc4" transform="rotate({{ $a }})"/>
@endforeach
</g>
@endfor @endfor
</svg>
