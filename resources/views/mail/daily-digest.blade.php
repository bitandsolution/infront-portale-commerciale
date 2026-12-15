{{-- Daily digest of the proposals (App\Mail\DailyDigestMail; D-541…D-543): no amount, no attachment. --}}
<x-mail::message>
# {{ $greeting }}

{{ $intro }}

@foreach ($sections as $section)
## {{ $section['title'] }}

<x-mail::table>
| {{ $columns[0] }} | {{ $columns[1] }} | {{ $columns[2] }} | {{ $columns[3] }} |
|:--|:--|:--|:--|
@foreach ($section['rows'] as $row)
| [{{ $row['number'] }}]({{ $row['url'] }}) | {{ $row['client'] }} | {{ $row['agent'] }} | {{ $row['note'] }} |
@endforeach
</x-mail::table>

@if ($section['more'])
{{ $section['more'] }}
@endif

@endforeach
<x-mail::button :url="$url">
{{ $action }}
</x-mail::button>

{{ $note }}
</x-mail::message>
