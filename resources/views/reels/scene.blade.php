@php
    /** @var \App\Domain\Reels\Data\ReelScript $script */
    $type = $scene['type'];
    $clubs = $script->clubs;
    $names = array_map(fn ($club) => $club->shortName, $clubs);
    $clubList = count($names) > 1
        ? implode(', ', array_slice($names, 0, -1)).' '.__('reel.and').' '.end($names)
        : ($names[0] ?? '');
    $compact = count($clubs) > 4;
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<style>
{!! $fontCss !!}
*{margin:0;padding:0;box-sizing:border-box}
html,body{width:1920px;height:1080px;background:transparent;font-family:'{{ \App\Domain\Documents\Services\DocumentFonts::FAMILY }}',sans-serif;color:#fff;overflow:hidden}
.band{position:absolute;left:0;top:0;width:24px;height:1080px;background:#CC0033}
.brand{position:absolute;left:96px;top:72px;font-weight:900;font-size:40px;letter-spacing:6px;text-transform:uppercase}
.brand b{color:#CC0033;font-weight:900}
.kicker{display:inline-block;background:#CC0033;color:#fff;font-weight:700;font-size:30px;letter-spacing:5px;text-transform:uppercase;padding:10px 20px 8px}
.kicker.plain{background:none;color:#CC0033;padding:0}
.h1{font-weight:900;font-size:120px;line-height:1.02;text-transform:uppercase}
.h2{font-weight:700;font-size:48px}
.shade-bottom{position:absolute;inset:0;background:linear-gradient(0deg,rgba(0,0,0,.85) 0%,rgba(0,0,0,.55) 45%,rgba(0,0,0,0) 70%)}
.shade{position:absolute;inset:0;background:linear-gradient(90deg,rgba(0,0,0,.80) 0%,rgba(0,0,0,.45) 60%,rgba(0,0,0,.15) 100%)}
.dim{position:absolute;inset:0;background:rgba(0,0,0,.62)}
.panel{position:absolute;left:96px;right:96px;bottom:110px}
.top{position:absolute;left:96px;right:96px;top:190px}
.chips{display:flex;gap:28px;flex-wrap:wrap}
.chip{background:rgba(0,0,0,.6);border-left:10px solid #CC0033;padding:22px 30px;min-width:330px}
.chip .v{font-weight:900;font-size:96px;line-height:1}
.chip .l{font-weight:700;font-size:24px;letter-spacing:3px;text-transform:uppercase;margin-top:10px}
.logo{width:150px;height:150px;border-radius:50%;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;flex:none}
.logo img{max-width:78%;max-height:78%}
.logo span{font-weight:900;font-size:40px;color:#15171c}
.grid{display:flex;flex-wrap:wrap;gap:36px 56px}
.club{display:flex;flex-direction:column;align-items:center;width:{{ $compact ? 190 : 230 }}px;text-align:center}
.club .n{font-weight:900;font-size:32px;text-transform:uppercase;margin-top:18px}
.club .t{font-weight:700;font-size:22px;letter-spacing:2px;text-transform:uppercase;color:#fff;opacity:.85;margin-top:6px}
.rows{display:flex;flex-direction:column;gap:18px}
.row{display:flex;align-items:center;gap:32px;background:rgba(0,0,0,.6);border-left:10px solid #CC0033;padding:16px 28px}
.row .logo{width:90px;height:90px}
.row .n{font-weight:900;font-size:40px;text-transform:uppercase;width:520px}
.row .m{display:flex;flex-direction:column;width:300px}
.row .m b{font-weight:900;font-size:48px;line-height:1}
.row .m i{font-style:normal;font-weight:700;font-size:20px;letter-spacing:2px;text-transform:uppercase;margin-top:6px}
.white{position:absolute;inset:0;background:#fff}
table{width:1728px;border-collapse:collapse;font-size:{{ $compact ? 26 : 32 }}px;color:#15171c}
th{background:#CC0033;color:#fff;text-align:left;padding:18px 24px;font-weight:700;letter-spacing:2px;text-transform:uppercase;font-size:24px}
td{padding:{{ $compact ? 14 : 20 }}px 24px;border-bottom:2px solid #e1e4e9;font-weight:700}
td.c{display:flex;align-items:center;gap:18px}
td.c .logo{width:56px;height:56px;border:2px solid #e1e4e9}
.total{position:absolute;right:96px;bottom:56px;text-align:right;color:#15171c}
.clientlogo{width:220px;height:220px;background:#fff;border-radius:12px;display:flex;align-items:center;justify-content:center;margin-bottom:36px}
.clientlogo img{max-width:85%;max-height:85%}
</style>
</head>
<body>
@if ($type === 'intro')
    @if ($layer === 'head')
        <div class="shade"></div><div class="band"></div>
        <div class="brand">{{ __('reel.brand') }} <b>{{ __('reel.brand_accent') }}</b></div>
        <div class="panel" style="bottom:240px">
            @if ($src = $asset($script->clientLogoPath))
                <div class="clientlogo"><img src="{{ $src }}" alt=""></div>
            @endif
            <div class="kicker">{{ $script->letter ? __('reel.proposal_variant', ['number' => $script->number, 'letter' => $script->letter]) : __('reel.proposal', ['number' => $script->number]) }} · {{ $script->seasonName }}</div>
            <div class="h1" style="margin-top:20px">{{ $script->clientName }}</div>
        </div>
    @else
        <div class="panel"><div class="h2">{{ __('reel.with_clubs', ['clubs' => $clubList]) }}</div></div>
    @endif
@elseif ($type === 'clubs')
    @if ($layer === 'head')
        <div class="dim"></div><div class="band"></div>
        <div class="brand">{{ __('reel.brand') }} <b>{{ __('reel.brand_accent') }}</b></div>
        <div class="top"><div class="kicker">{{ __('reel.clubs_kicker') }}</div>
            <div class="h1" style="font-size:88px;margin-top:12px">{{ count($clubs) === 1 ? __('reel.clubs_title_one') : __('reel.clubs_title', ['count' => count($clubs)]) }}</div></div>
    @else
        <div class="top" style="top:470px"><div class="grid">
            @foreach ($clubs as $club)
                <div class="club">
                    <div class="logo" style="border:6px solid {{ $club->color }}">
                        @if ($src = $asset($club->logoPath))<img src="{{ $src }}" alt="">@else<span>{{ mb_substr($club->shortName, 0, 3) }}</span>@endif
                    </div>
                    <div class="n">{{ $club->shortName }}</div>
                    @if ($club->tier)<div class="t">{{ $club->tier }}</div>@endif
                </div>
            @endforeach
        </div></div>
    @endif
@elseif ($type === 'network')
    @if ($layer === 'head')
        <div class="dim"></div><div class="band"></div>
        <div class="brand">{{ __('reel.brand') }} <b>{{ __('reel.brand_accent') }}</b></div>
        <div class="top"><div class="kicker">{{ count($clubs) === 1 ? $clubs[0]->name : __('reel.network_kicker') }}</div>
            <div class="h1" style="font-size:88px;margin-top:12px">{{ __('reel.network_title') }}</div></div>
    @else
        <div class="top" style="top:520px"><div class="chips">
            @foreach ($script->network as $code => $value)
                <div class="chip" style="min-width:500px"><div class="v" style="font-size:120px">{{ $kpi($value) }}</div><div class="l">{{ __('reel.kpi.'.$code) }}</div></div>
            @endforeach
        </div></div>
    @endif
@elseif ($type === 'format')
    @php $format = $formats[$scene['format']]; @endphp
    @if ($layer === 'head')
        @php $rowsHeight = min(count($format['clubs']), 5) * 140; @endphp
        <div class="shade-bottom"></div><div class="band"></div>
        <div class="panel" style="bottom:{{ 130 + $rowsHeight }}px"><div class="kicker">{{ __('reel.format_kicker') }}</div>
            <div class="h1" style="font-size:96px;margin-top:14px">{{ $format['name'] }}</div></div>
    @else
        <div class="panel" style="bottom:70px"><div class="rows">
            @foreach (array_slice($format['clubs'], 0, 5) as $club)
                <div class="row">
                    <div class="logo">@if ($src = $asset($club->logoPath))<img src="{{ $src }}" alt="">@else<span style="font-size:24px">{{ mb_substr($club->shortName, 0, 3) }}</span>@endif</div>
                    <div class="n">{{ $club->shortName }}</div>
                    <div class="m"><b>{{ $minutes($club->ledSeconds) }}</b><i>{{ __('reel.per_match') }}</i></div>
                    <div class="m"><b>{{ $club->spotsPerMatch() }}</b><i>{{ __('reel.spots_per_match') }}</i></div>
                    <div class="m"><b>{{ $club->matches }}</b><i>{{ __('reel.matches') }}</i></div>
                </div>
            @endforeach
        </div></div>
    @endif
@elseif ($type === 'mockup')
    <div class="shade-bottom"></div><div class="band"></div>
    <div class="panel" style="bottom:90px"><div class="kicker">{{ __('reel.mockup_kicker') }}</div>
        <div class="h1" style="font-size:80px;margin-top:14px">{{ $script->clientName }} · {{ $formats[$scene['format']]['name'] }}</div></div>
@elseif ($type === 'campaign')
    @if ($layer === 'head')
        <div class="dim"></div><div class="band"></div>
        <div class="brand">{{ __('reel.brand') }} <b>{{ __('reel.brand_accent') }}</b></div>
        <div class="top"><div class="kicker">{{ __('reel.campaign_kicker') }}</div>
            <div class="h1" style="font-size:88px;margin-top:12px">{{ __('reel.campaign_title', ['client' => $script->clientName]) }}</div></div>
    @else
        <div class="top" style="top:520px"><div class="chips">
            <div class="chip"><div class="v" style="font-size:120px">{{ $script->months }}</div><div class="l">{{ __('reel.months') }}</div></div>
            <div class="chip"><div class="v" style="font-size:120px">{{ $integer($script->matches) }}</div><div class="l">{{ __('reel.home_matches') }}</div></div>
            <div class="chip"><div class="v" style="font-size:120px">{{ $integer($script->spots) }}</div><div class="l">{{ __('reel.spots') }}</div></div>
            @if ($script->topMatches)
                <div class="chip"><div class="v" style="font-size:120px">{{ $script->topMatches }}</div><div class="l">{{ __('reel.top_matches') }}</div></div>
            @endif
        </div></div>
    @endif
@elseif ($type === 'recap')
    @if ($layer === 'base')
        <div class="white"></div><div class="band"></div>
        <div class="brand" style="color:#15171c">{{ __('reel.brand') }} <b>{{ __('reel.brand_accent') }}</b></div>
        <div style="position:absolute;left:96px;top:160px;color:#15171c"><div class="kicker plain">{{ __('reel.recap_kicker') }}</div>
            <div class="h1" style="font-size:72px;margin-top:10px">{{ $script->clientName }} · {{ $script->seasonName }}</div></div>
    @elseif ($layer === 'body')
        <div style="position:absolute;left:96px;top:{{ $compact ? 300 : 320 }}px">
            <table>
                <tr><th>{{ __('reel.col_club') }}</th><th>{{ __('reel.col_partnership') }}</th><th>{{ __('reel.col_led') }}</th><th>{{ __('reel.col_matches') }}</th><th>{{ __('reel.col_hospitality') }}</th></tr>
                @foreach (array_slice($clubs, 0, 10) as $club)
                    <tr>
                        <td class="c"><span class="logo">@if ($src = $asset($club->logoPath))<img src="{{ $src }}" alt="">@endif</span>{{ $club->name }}</td>
                        <td>{{ $club->tier ?? __('reel.none') }}</td>
                        <td>{{ $club->formatName && $club->ledSeconds > 0 ? $club->formatName.' '.$minutes($club->ledSeconds) : __('reel.none') }}</td>
                        <td>{{ $club->matches ?: __('reel.none') }}</td>
                        <td>{{ $club->seats === [] ? __('reel.none') : implode(', ', array_map(fn ($s) => __('reel.seats', ['count' => $s['seats'], 'name' => $s['name']]), $club->seats)) }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @else
        <div class="total"><div class="kicker plain" style="color:#5b6270">{{ __('reel.total') }}</div>
            <div class="h1" style="font-size:84px">{{ $amount($script->finalTotal) }}</div>
            <div style="font-size:24px;color:#5b6270;margin-top:8px;font-weight:400">{{ __('reel.vat') }}</div></div>
    @endif
@endif
</body>
</html>
