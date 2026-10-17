@if ($paginator->hasPages())
    <nav class="tl-pagination" role="navigation" aria-label="{{ __('public/blog.pagination_label') }}">
        <ul class="tl-pagination__list">
            <li class="tl-pagination__item tl-pagination__item--prev">
                @if ($paginator->onFirstPage())
                    <span class="tl-pagination__link is-disabled" aria-disabled="true"><span aria-hidden="true" class="tl-pagination__arrow">‹</span><span class="tl-pagination__label">{{ __('public/blog.previous') }}</span></span>
                @else
                    <a class="tl-pagination__link" href="{{ $paginator->previousPageUrl() }}" rel="prev"><span aria-hidden="true" class="tl-pagination__arrow">‹</span><span class="tl-pagination__label">{{ __('public/blog.previous') }}</span></a>
                @endif
            </li>

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="tl-pagination__item tl-pagination__item--num"><span class="tl-pagination__gap" aria-hidden="true">…</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li class="tl-pagination__item tl-pagination__item--num">
                            @if ($page == $paginator->currentPage())
                                <span class="tl-pagination__link is-current" aria-current="page" aria-label="{{ __('public/blog.current_page', ['page' => $page]) }}">{{ $page }}</span>
                            @else
                                <a class="tl-pagination__link" href="{{ $url }}" aria-label="{{ __('public/blog.go_to_page', ['page' => $page]) }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li class="tl-pagination__item tl-pagination__item--status" aria-hidden="true">{{ __('public/blog.page_of', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</li>

            <li class="tl-pagination__item tl-pagination__item--next">
                @if ($paginator->hasMorePages())
                    <a class="tl-pagination__link" href="{{ $paginator->nextPageUrl() }}" rel="next"><span class="tl-pagination__label">{{ __('public/blog.next') }}</span><span aria-hidden="true" class="tl-pagination__arrow">›</span></a>
                @else
                    <span class="tl-pagination__link is-disabled" aria-disabled="true"><span class="tl-pagination__label">{{ __('public/blog.next') }}</span><span aria-hidden="true" class="tl-pagination__arrow">›</span></span>
                @endif
            </li>
        </ul>
    </nav>
@endif
