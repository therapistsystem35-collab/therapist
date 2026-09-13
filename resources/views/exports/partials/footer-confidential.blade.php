{{--
  Table-style confidential footer.
  Props: $left (string|HtmlString), $right (string|HtmlString, optional)
--}}
@php
    $left = $left ?? 'TheraLink · Confidential · Not for redistribution';
@endphp
    <table class="footer">
        <tr>
            <td>{!! $left !!}</td>
            @isset($right)
                <td style="text-align: right">{!! $right !!}</td>
            @endisset
        </tr>
    </table>
