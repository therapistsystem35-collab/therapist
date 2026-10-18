@if (count($toc) >= 3)
    @if ($variant === 'mobile')
        <details class="tl-article__toc tl-article__toc--mobile">
            <summary>{{ __('public/blog.on_this_page') }}</summary>
            <ol>
                @foreach ($toc as $item)<li><a href="#{{ $item['id'] }}">{{ $item['title'] }}</a></li>@endforeach
            </ol>
        </details>
    @else
        <nav class="tl-article__toc" aria-labelledby="toc-heading">
            <h2 id="toc-heading">{{ __('public/blog.on_this_page') }}</h2>
            <ol>
                @foreach ($toc as $item)<li><a href="#{{ $item['id'] }}">{{ $item['title'] }}</a></li>@endforeach
            </ol>
        </nav>
    @endif
@endif
