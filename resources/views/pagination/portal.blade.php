{{-- Portal pagination — plain markup styled by .pager in portal.css.
     Replaces Laravel's default Tailwind view (Tailwind is not loaded in this app). --}}
@if ($paginator->hasPages())
<nav role="navigation" aria-label="{{ __('fedex.pagination') ?? 'Pagination' }}">
  @if ($paginator->onFirstPage())
    <span aria-disabled="true" aria-label="{{ __('fedex.previous') ?? 'Previous' }}">&lsaquo;</span>
  @else
    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('fedex.previous') ?? 'Previous' }}">&lsaquo;</a>
  @endif

  @foreach ($elements as $element)
    @if (is_string($element))
      <span aria-disabled="true">{{ $element }}</span>
    @endif
    @if (is_array($element))
      @foreach ($element as $page => $url)
        @if ($page == $paginator->currentPage())
          <span aria-current="page">{{ $page }}</span>
        @else
          <a href="{{ $url }}" aria-label="{{ __('fedex.page') ?? 'Page' }} {{ $page }}">{{ $page }}</a>
        @endif
      @endforeach
    @endif
  @endforeach

  @if ($paginator->hasMorePages())
    <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('fedex.next') ?? 'Next' }}">&rsaquo;</a>
  @else
    <span aria-disabled="true" aria-label="{{ __('fedex.next') ?? 'Next' }}">&rsaquo;</span>
  @endif
</nav>
<p class="small" style="text-align:center;margin:8px 0 0">
  {{ __('fedex.showing') ?? 'Showing' }} {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}
  {{ __('fedex.of') ?? 'of' }} {{ $paginator->total() }}
</p>
@endif
