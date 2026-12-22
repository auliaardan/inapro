@if ($paginator->hasPages())
<nav class="pager" aria-label="Pages">
  <span>{{ $paginator->firstItem() }} to {{ $paginator->lastItem() }} of {{ number_format($paginator->total()) }}</span>
  @if ($paginator->previousPageUrl())<a class="btn" rel="prev" href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif
  @if ($paginator->nextPageUrl())<a class="btn" rel="next" href="{{ $paginator->nextPageUrl() }}">Next</a>@endif
</nav>
@endif
