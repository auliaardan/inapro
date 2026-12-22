@props(['group'])
@if ($group)<span class="risk {{ $group }}">{{ config("registry.risk.$group") }}</span>@else<span class="risk none">Not classified</span>@endif
