@props(['rows', 'unit' => '', 'max' => null, 'ramp' => false])
@php($top = $max ?? max(1, ...array_column($rows, 'value') ?: [1]))
<table class="bars"><tbody>
@foreach ($rows as $i => $r)
<tr><th scope="row">{{ $r['label'] }}</th><td><span class="track"><i @if ($ramp) class="r{{ $i + 1 }}" @endif style="width:{{ round(100 * $r['value'] / $top, 1) }}%"></i></span></td><td class="num">{{ number_format($r['value']) }}{{ $unit }}</td></tr>
@endforeach
</tbody></table>
