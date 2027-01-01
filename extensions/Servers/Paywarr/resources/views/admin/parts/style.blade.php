{{-- The look of every page with figures. Colors are the admin's own, in light and dark; a chart never names one. --}}
<style>
    .pw-in{--i-card:var(--c-paper,var(--studio-panel,#fff));--i-line:color-mix(in srgb,currentColor 14%,transparent);--i-soft:color-mix(in srgb,currentColor 70%,var(--i-card));--i-well:color-mix(in srgb,currentColor 5%,var(--i-card));--i-a:var(--primary-600);--i-chart:var(--pw-chart-1,var(--i-a));--i-2:var(--pw-chart-2,#5b5fd6);--i-3:var(--pw-chart-3,#12876f);--i-4:var(--pw-chart-4,#b07a10);--i-good:#0b6b4a;--i-bad:#a92a22;display:grid;gap:1.25rem;font-variant-numeric:tabular-nums}
    .dark .pw-in{--i-card:var(--c-paper,var(--studio-panel,#18181b));--i-a:var(--primary-400);--i-chart:var(--pw-chart-1,var(--i-a));--i-2:var(--pw-chart-2,#7f83ee);--i-3:var(--pw-chart-3,#1f9c82);--i-4:var(--pw-chart-4,#b98a1e);--i-good:#6fd9ad;--i-bad:#ff9d94}
    .pw-in>*,.pw-in .i-two>*{min-width:0}
    .pw-in h2{font-size:1.15rem;font-weight:650;line-height:1.3;text-wrap:balance}.pw-in h3{font-size:1rem;font-weight:650}
    .pw-in p{margin:0}.pw-in ul,.pw-in ol,.pw-in dl,.pw-in dd{margin:0;padding:0;list-style:none}
    .pw-in .i-soft{color:var(--i-soft);font-size:.92rem;max-width:75ch}
    .pw-in .i-card{background:var(--i-card);border:1px solid var(--i-line);border-radius:1rem;padding:1.4rem 1.5rem}.pw-in h2+.i-soft{margin:.2rem 0 1rem}
    .pw-in .i-bar{display:flex;flex-wrap:wrap;gap:.75rem;align-items:center}
    .pw-in .i-seg{display:inline-flex;border:1px solid var(--i-line);border-radius:.8rem;background:var(--i-well);padding:3px}
    .pw-in .i-seg button{min-height:2.6rem;padding:0 1rem;border-radius:.6rem;font-weight:600;color:var(--i-soft);white-space:nowrap}
    .pw-in .i-seg [aria-pressed=true]{background:var(--i-card);color:inherit;box-shadow:0 0 0 1px var(--i-line)}
    .pw-in label{display:inline-flex;align-items:center;gap:.5rem;min-height:2.75rem}
    .pw-in select{min-height:2.75rem;max-width:14rem;border:1px solid var(--i-line);border-radius:.6rem;background-color:var(--i-card);color:inherit;padding:0 2.25rem 0 .8rem;background-position:right .6rem center}
    .pw-in :focus-visible{outline:2px solid var(--i-a);outline-offset:2px}
    .pw-in .i-go{display:inline-flex;align-items:center;min-height:2.75rem;font-weight:600;color:var(--i-a);text-underline-offset:.2em}.pw-in .i-go:hover{text-decoration:underline}
    .pw-in .is-up{color:var(--i-good)}.pw-in .is-down{color:var(--i-bad)}

    .pw-in .i-stage{padding:0;overflow:hidden}.pw-in .i-stage>:not(.i-tabs){margin-inline:1.6rem}.pw-in .i-stage>.i-chart{margin-block:1.5rem 1.1rem}
    .pw-in .i-tabs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1px;background:var(--i-line);border-bottom:1px solid var(--i-line)}
    .pw-in .i-tabs[data-n="1"]{grid-template-columns:1fr}.pw-in .i-tabs[data-n="2"]{grid-template-columns:repeat(2,minmax(0,1fr))}.pw-in .i-tabs:is([data-n="3"],[data-n="5"],[data-n="6"]){grid-template-columns:repeat(3,minmax(0,1fr))}
    .pw-in .i-tabs button,.pw-in .i-tabs>span{display:flex;flex-direction:column;gap:.1rem;align-items:flex-start;padding:1.05rem 1.5rem .95rem;background:var(--i-card);text-align:start;box-shadow:inset 0 0 0 var(--i-chart);transition:box-shadow 180ms ease-out}
    .pw-in .i-tabs button:hover{background:var(--i-well)}.pw-in .i-tabs button:focus-visible{outline-offset:-3px}
    .pw-in .i-tabs [aria-pressed=true]{box-shadow:inset 0 -3px 0 var(--i-chart)}
    .pw-in .i-tabs span{font-size:.92rem;color:var(--i-soft)}.pw-in .i-tabs strong{font-size:1.65rem;font-weight:650;line-height:1.2;letter-spacing:-.015em;overflow-wrap:anywhere;color:var(--i-soft)}.pw-in .i-tabs [aria-pressed=true] strong{color:inherit}
    .pw-in .i-tabs small{font-size:.86rem;color:var(--i-soft)}.pw-in .i-tabs small.is-up{color:var(--i-good);font-weight:600}.pw-in .i-tabs small.is-down{color:var(--i-bad);font-weight:600}

    .pw-in .i-plot{position:relative;height:var(--i-tall,18rem);margin-inline-start:4.6rem;cursor:crosshair;touch-action:pan-y}
    .pw-in .i-chart[data-small]{--i-tall:9.5rem}.pw-in .i-chart[data-small] .i-plot,.pw-in .i-chart[data-small] .i-axis{margin-inline-start:0}.pw-in .i-chart[data-small] .i-grid span{display:none}.pw-in .i-chart[data-scale]{padding-top:1.4rem}.pw-in .i-chart[data-scale] .i-grid:first-of-type span{display:block;inset-inline:0 auto;margin:0;top:-1.35rem}
    .pw-in .i-plot.is-open{cursor:pointer}
    .pw-in .i-plot svg{position:absolute;inset:0;width:100%;height:100%;overflow:visible}
    .pw-in .i-plot path{fill:none;stroke:var(--i-chart);stroke-width:2.25;vector-effect:non-scaling-stroke;stroke-linejoin:round;stroke-linecap:round}
    .pw-in .i-plot .is-area{fill:color-mix(in srgb,var(--i-chart) 11%,transparent);stroke:none}.pw-in .i-plot .is-before{stroke:var(--i-soft);stroke-width:1.75;stroke-dasharray:4 5}
    .pw-in .i-cols{position:absolute;inset:0;display:flex}
    .pw-in .i-cols i{flex:1;min-width:0;position:relative}
    .pw-in .i-cols i::before{content:"";position:absolute;inset:var(--y) max(8%,.5px) 0;min-height:2px;border-radius:min(4px,.3vw) min(4px,.3vw) 0 0;background:var(--fill,var(--i-chart))}
    .pw-in .i-cols i[data-zero]::before{background:var(--i-soft);opacity:.45}
    .pw-in .i-cols i[data-gap]::before{display:none}
    .pw-in .i-cols i[data-part]::before{background:repeating-linear-gradient(-45deg,var(--i-chart) 0 3px,color-mix(in srgb,var(--i-chart) 45%,var(--i-card)) 3px 6px)}
    .pw-in .i-cols i::after{content:"";position:absolute;inset:var(--was) 0 auto;border-top:2px dashed color-mix(in srgb,currentColor 75%,var(--i-card));display:var(--is-was,none)}
    .pw-in .i-cols i.is-on,.pw-in .i-cols i[data-chosen]{background:var(--i-well)}
    .pw-in .i-both .i-cols{inset-block:0 50%}.pw-in .i-both .i-lows{position:absolute;inset:50% 0 0;display:flex}.pw-in .i-lows i{flex:1;position:relative}.pw-in .i-lows i::before{content:"";position:absolute;inset:1px 8% auto;height:var(--low);border-radius:0 0 4px 4px;background:var(--i-2)}
    .pw-in .i-grid{position:absolute;inset-inline:0;border-top:1px solid var(--i-line)}.pw-in .i-grid span{position:absolute;inset-inline-end:100%;margin-inline-end:.7rem;top:-.65rem;font-size:.82rem;color:var(--i-soft);white-space:nowrap}
    .pw-in .i-gap{position:absolute;inset-block:0;background:repeating-linear-gradient(-45deg,var(--i-line) 0 1px,transparent 1px 7px)}
    .pw-in .i-gap b{position:absolute;top:.5rem;left:50%;transform:translateX(-50%);padding:.1rem .5rem;border-radius:.4rem;background:var(--i-card);font-size:.82rem;font-weight:600;white-space:nowrap}
    .pw-in .i-at{position:absolute;inset-block:0;width:1px;background:currentColor;pointer-events:none}.pw-in .i-at::after{content:"";position:absolute;top:var(--y);left:-5px;width:11px;height:11px;margin-top:-5px;border-radius:50%;background:var(--i-chart);box-shadow:0 0 0 3px var(--i-card);display:var(--dot)}
    .pw-in .i-tip{position:absolute;z-index:2;top:.35rem;pointer-events:none;width:max-content;max-width:min(17rem,100%);padding:.6rem .8rem;border-radius:.65rem;background:var(--i-card);border:1px solid var(--i-line);box-shadow:0 10px 28px -12px rgb(0 0 0/.45);font-size:.88rem;line-height:1.4}
    .pw-in .i-tip b{display:block;font-size:1.05rem;font-weight:650}.pw-in .i-tip span{display:block;color:var(--i-soft)}
    .pw-in .i-axis{position:relative;height:1.7rem;margin-inline-start:4.6rem;font-size:.82rem;color:var(--i-soft)}.pw-in .i-axis span{position:absolute;top:.5rem;transform:translateX(-50%);white-space:nowrap}
    .pw-in .i-foot{display:flex;flex-wrap:wrap;justify-content:space-between;gap:.5rem 1.5rem;align-items:center;padding-bottom:1rem}
    .pw-in .i-key{display:flex;flex-wrap:wrap;gap:.3rem 1.1rem;font-size:.88rem;color:var(--i-soft)}.pw-in .i-key span{display:inline-flex;align-items:center;gap:.5rem}.pw-in .i-key i{width:1rem;height:.7rem;border-radius:.2rem;background:var(--k,var(--i-chart))}.pw-in .i-key .is-dash{height:0;border-radius:0;background:none;border-top:2px dashed currentColor}
    .pw-in .i-swap{min-height:2.75rem;font-weight:600;text-decoration:underline;text-underline-offset:.25em;text-decoration-color:var(--i-line);font-size:.92rem}.pw-in .i-swap:hover{text-decoration-color:currentColor}
    .pw-in .i-chart .i-scroll{max-height:24rem;overflow:auto}
    .pw-in .i-drill{border-top:1px solid var(--i-line);padding:1.1rem 0 1.2rem}.pw-in .i-drill ul{max-width:34rem;margin-top:.4rem}

    .pw-in .i-many{display:grid;gap:1.25rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,14.5rem),1fr))}.pw-in .i-many .i-card{padding:1.1rem 1.25rem .5rem;min-width:0}.pw-in .i-many .i-chart{--i-tall:7.5rem;padding-top:0}.pw-in .i-many .i-plot.i-plot{margin-top:1.9rem}.pw-in .i-many .i-axis span:nth-last-child(even){display:none}.pw-in .i-many :is(.i-tip,.i-key){display:none}
    .pw-in .i-lead{font-size:.92rem}.pw-in .i-lead :is(a,span){color:var(--i-soft)}.pw-in .i-lead a:hover{text-decoration:underline;text-underline-offset:.25em}.pw-in .i-lead strong{display:block;font-size:1.65rem;font-weight:650;line-height:1.25;letter-spacing:-.015em}.pw-in .i-lead span{display:block;min-height:1.5em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .pw-in .i-two{display:grid;gap:1.25rem;grid-template-columns:repeat(2,minmax(0,1fr))}
    .pw-in .i-two:not(:has(>:nth-child(2))){grid-template-columns:minmax(0,1fr)}
    .pw-in .i-col{display:grid;gap:1.25rem;align-content:start;min-width:0}.pw-in .i-col>*{min-width:0}.pw-in .i-two:has(>.i-col:not(:has(*))){grid-template-columns:minmax(0,1fr)}.pw-in .i-col:not(:has(*)){display:none}
    .pw-in .i-whole{display:flex;gap:2px;height:.9rem;margin:.9rem 0 .6rem}.pw-in .i-whole i{min-width:3px;border-radius:.2rem;background:var(--k)}
    .pw-in .i-dot{display:inline-block;width:.7rem;height:.7rem;border-radius:.2rem;background:var(--k);margin-inline-end:.6rem}
    .pw-in .i-1{--k:var(--i-chart)}.pw-in .i-2{--k:var(--i-2)}.pw-in .i-3{--k:var(--i-3)}.pw-in .i-4{--k:var(--i-4)}.pw-in .i-rest{--k:repeating-linear-gradient(-45deg,var(--i-soft) 0 2px,var(--i-line) 2px 5px)}
    .pw-in .i-meters li{padding:.55rem 0}.pw-in .i-meters p{display:flex;justify-content:space-between;gap:1rem;font-weight:600}.pw-in .i-meters li>i{display:block;height:.45rem;margin-top:.4rem;border-radius:.3rem;background:linear-gradient(90deg,var(--i-chart) calc(var(--v)*100%),var(--i-well) 0)}
    .pw-in .i-rows li{display:flex;justify-content:space-between;gap:1rem;padding:.5rem 0;border-bottom:1px solid var(--i-line)}.pw-in .i-rows li:last-child{border:0}
    .pw-in .i-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(10rem,1fr));gap:1rem 1.5rem}.pw-in .i-facts dt{color:var(--i-soft);font-size:.92rem}.pw-in .i-facts dd{font-size:1.3rem;font-weight:650;line-height:1.3;overflow-wrap:anywhere}.pw-in .i-facts small{display:block;font-size:.86rem;font-weight:400;color:var(--i-soft)}
    .pw-in table{width:100%;border-collapse:collapse;font-size:.95rem}.pw-in th{font-weight:600;color:var(--i-soft);text-align:start;font-size:.88rem}.pw-in th,.pw-in td{padding:.65rem .9rem .65rem 0;border-bottom:1px solid var(--i-line);vertical-align:middle}.pw-in :is(th,td):last-child{padding-inline-end:0}.pw-in tr:last-child>td{border-bottom:0}.pw-in .is-n{text-align:end;white-space:nowrap}.pw-in .i-scroll{overflow-x:auto}
    .pw-in td a:not(.i-go){font-weight:600;text-decoration:underline;text-decoration-color:var(--i-line);text-underline-offset:.25em}.pw-in td a:hover{text-decoration-color:currentColor}
    .pw-in .i-spark{width:5.5rem;height:1.6rem;overflow:visible}.pw-in .i-spark path{fill:none;stroke:var(--i-soft);stroke-width:1.75;vector-effect:non-scaling-stroke;stroke-linejoin:round;stroke-linecap:round}.pw-in .is-less .i-spark path{stroke:var(--i-bad)}.pw-in .is-less b{color:var(--i-bad)}
    .pw-in .i-busy{display:grid;grid-template-columns:2.6rem repeat(8,minmax(0,1fr));gap:3px;font-size:.82rem;color:var(--i-soft)}.pw-in .i-busy i{height:1.6rem;border-radius:.3rem;background:color-mix(in srgb,var(--i-chart) calc(var(--v)*85% + 8%),var(--i-card))}.pw-in .i-busy i[data-few]{background:repeating-linear-gradient(-45deg,var(--i-line) 0 1px,transparent 1px 5px)}
    @media(max-width:64rem){.pw-in .i-two{grid-template-columns:minmax(0,1fr)}}
    @media(max-width:40rem){
        .pw-in .i-axis span:nth-last-child(even):nth-last-child(-n+2):not(:nth-child(-n+4)){display:none}
        .pw-in .i-card{padding:1.1rem}.pw-in .i-stage{padding:0}.pw-in .i-stage>:not(.i-tabs){margin-inline:1.1rem}
        .pw-in .i-seg{display:flex;width:100%}.pw-in .i-seg button{flex:1;min-height:2.75rem;padding:0 .3rem}
        .pw-in .i-tabs.i-tabs{grid-template-columns:repeat(2,minmax(0,1fr))}.pw-in .i-tabs[data-n="1"]{grid-template-columns:1fr}.pw-in .i-tabs:not([data-n="1"])>:last-child:nth-child(odd){grid-column:1/-1}.pw-in .i-tabs button,.pw-in .i-tabs>span{padding:.8rem 1rem}.pw-in .i-tabs strong{font-size:1.3rem}
        .pw-in .i-chart:not([data-small]){--i-tall:15rem}.pw-in .i-plot{margin-top:1.4rem}.pw-in .i-chart[data-small] .i-plot{margin-top:0}.pw-in .i-plot,.pw-in .i-axis{margin-inline-start:0}.pw-in .i-grid span{inset-inline:0 auto;top:-1.3rem;margin:0;z-index:1;background:var(--i-card);padding-inline-end:.3rem}.pw-in [data-form=bars] .i-grid:not(:first-child) span{display:none}
        .pw-in .is-wide{display:none}
    }
    @media(prefers-reduced-motion:reduce){.pw-in *{transition:none!important}}
</style>
