@php
    /** The canvas and its settings panel; included by any host using InteractsWithFlowBuilder. */
    ['cards' => $cards, 'start' => $start, 'flowDefinition' => $flowDefinition, 'player' => $player, 'log' => $log] = $this->flowCanvas();
    $startSelected = $this->flowSelected === $this::FLOW_START;
    $selectedCard = collect($cards)->firstWhere('id', $this->flowSelected);
    // On a phone the panel is a bottom sheet, shown only while there is something in it.
    $hasSheet = $this->flowTesting || $startSelected || is_array($selectedCard);
@endphp

<div @class(['ffb', 'is-testing' => $this->flowTesting, 'has-sheet' => $hasSheet]) data-testid="flow-builder" x-data="{ dragging: null, over: null, sheet: true }"
    x-on:flow-test-focus.window="$nextTick(() => { const card = $el.querySelector('[data-testid=&quot;flow-card-' + $event.detail.id + '&quot;]'); if (card && window.matchMedia('(max-width: 47.99rem)').matches) { sheet = false } card?.scrollIntoView({ block: 'center', behavior: 'smooth' }) })"
>
    <section class="ffb__canvas" aria-label="{{ __('flow-builder::flow.canvas') }}" x-on:click="if ($event.target.closest('button')) sheet = true">
        @if ($this->flowHasDryRun())
            <div class="ffb__toolbar">
                @if ($this->flowTesting)
                    <x-filament::button color="gray" size="sm" icon="heroicon-m-stop" wire:click="stopFlowTest" data-testid="flow-test-stop">
                        {{ __('flow-builder::flow.test.stop') }}
                    </x-filament::button>
                @else
                    <x-filament::button color="gray" size="sm" icon="heroicon-m-play" wire:click="startFlowTest" data-testid="flow-test-start">
                        {{ __('flow-builder::flow.test.button') }}
                    </x-filament::button>
                @endif
            </div>
        @endif

        <ol class="ffb__flow">
            <li class="ffb__item">
                @if ($start['selectable'])
                    <button
                        type="button"
                        wire:click="selectFlowNode({{ \Illuminate\Support\Js::from($this::FLOW_START) }})"
                        @class(['ffb__node', 'ffb__node--fixed', 'ffb__node--button', 'is-selected' => $startSelected, 'has-problem' => $start['problems'] !== []])
                        aria-pressed="{{ $startSelected ? 'true' : 'false' }}"
                        data-testid="flow-start"
                    >
                        @include('flow-builder::livewire.partials.start', ['start' => $start])
                    </button>
                @else
                    <div class="ffb__node ffb__node--fixed" data-testid="flow-start">
                        @include('flow-builder::livewire.partials.start', ['start' => $start])
                    </div>
                @endif
            </li>

            @include('flow-builder::livewire.partials.lane', ['laneCards' => $cards, 'lane' => '', 'laneAfter' => __('flow-builder::flow.start_kind')])

            <li class="ffb__item">
                <div class="ffb__node ffb__node--fixed" data-testid="flow-finish">
                    <span class="ffb__head">
                        <span class="ffb__icon ffb__icon--success"><x-filament::icon icon="heroicon-m-flag" /></span>
                        <span>
                            <span class="ffb__kind">{{ __('flow-builder::flow.finish_kind') }}</span>
                            <span class="ffb__name">{{ $flowDefinition->finishLabel() }}</span>
                        </span>
                    </span>
                </div>
            </li>
        </ol>
    </section>

    <aside class="ffb__panel" aria-label="{{ __('flow-builder::flow.panel.label') }}" data-testid="flow-panel" x-bind:class="{ 'is-collapsed': ! sheet }">
        @if ($hasSheet)
            <div class="ffb__sheet-bar">
                <button
                    type="button"
                    class="ffb__sheet-handle"
                    x-on:click="sheet = ! sheet"
                    x-bind:aria-expanded="sheet ? 'true' : 'false'"
                    aria-label="{{ __('flow-builder::flow.panel.label') }}"
                    data-testid="flow-sheet-toggle"
                ><span></span></button>
                <button
                    type="button"
                    class="ffb__sheet-close"
                    wire:click="{{ $this->flowTesting ? 'stopFlowTest' : 'selectFlowNode(null)' }}"
                    aria-label="{{ __('flow-builder::flow.test.close') }}"
                    data-testid="flow-sheet-close"
                ><x-filament::icon icon="heroicon-m-x-mark" /></button>
            </div>
        @endif

        @if ($this->flowTesting && is_array($player))
            @php
                $simulation = $player['simulation'];
                $waiting = $player['waiting'] === null ? null : collect($log)->firstWhere('id', $player['waiting']);
                $record = $this->flowTestRecord;
                $waitingStep = $player['waiting'] === null ? null : $this->currentFlow()->find($player['waiting']);
                $waitingOutcomes = $waitingStep === null ? [] : ($flowDefinition->stepType($waitingStep->type)?->outcomes($waitingStep, $flowDefinition) ?? []);
            @endphp
            <div class="ffb__test-panel" data-testid="flow-test-panel">
                <p class="ffb__kind">{{ __('flow-builder::flow.test.kind') }}</p>
                <h2 class="ffb__panel-title">{{ __('flow-builder::flow.test.heading') }}</h2>

                <div @class(['ffb__test-result', 'ffb__test-result--'.($player['done'] ? $simulation->end : ($waiting !== null ? 'waiting' : 'running'))]) data-testid="flow-test-result">
                    <p class="ffb__label">{{ __('flow-builder::flow.test.outcome') }}</p>
                    <p class="ffb__test-outcome" data-testid="flow-test-outcome">
                        @if ($player['done'] || $waiting !== null)
                            {{ $simulation->outcome }}
                        @elseif ($player['revealed'] === 0)
                            {{ __('flow-builder::flow.test.not_started') }}
                        @else
                            {{ __('flow-builder::flow.test.running') }}
                        @endif
                    </p>
                    <p class="ffb__help" data-testid="flow-test-progress">{{ __('flow-builder::flow.test.progress', ['done' => $player['revealed'], 'total' => count($player['visited'])]) }} · {{ trans_choice('flow-builder::flow.test.through', $simulation->passedCount(), ['count' => $simulation->passedCount()]) }}</p>

                    <div class="ffb__test-controls">
                        <x-filament::button size="sm" icon="heroicon-m-forward" wire:click="flowTestNext" :disabled="$player['done'] || $waiting !== null" data-testid="flow-test-next">
                            {{ __('flow-builder::flow.test.next') }}
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" icon="heroicon-m-play" wire:click="flowTestRunAll" :disabled="$player['done'] || $waiting !== null" data-testid="flow-test-run-all">
                            {{ __('flow-builder::flow.test.run_all') }}
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" icon="heroicon-m-arrow-path" wire:click="flowTestReset" data-testid="flow-test-reset">
                            {{ __('flow-builder::flow.test.reset') }}
                        </x-filament::button>
                    </div>
                </div>

                @if ($waiting !== null)
                    <div class="ffb__test-decide" role="group" aria-labelledby="ffb-decide-title" data-testid="flow-test-decide" x-init="sheet = true">
                        <p class="ffb__label" id="ffb-decide-title">{{ __('flow-builder::flow.test.decide_heading') }}</p>
                        <p class="ffb__help">{{ __('flow-builder::flow.test.decide_help', ['step' => $waiting['name']]) }}</p>
                        <div class="ffb__test-controls">
                            @foreach ($waitingOutcomes as $outcome)
                                <x-filament::button
                                    size="sm"
                                    :color="$outcome->tone === 'danger' ? 'danger' : ($outcome->tone === 'warning' ? 'warning' : ($outcome->tone === 'gray' ? 'gray' : 'primary'))"
                                    outlined
                                    wire:click="flowTestDecide({{ \Illuminate\Support\Js::from($waiting['id']) }}, {{ \Illuminate\Support\Js::from($outcome->key) }})"
                                    data-testid="flow-test-decide-{{ $outcome->key }}"
                                >
                                    {{ $outcome->label }}
                                </x-filament::button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <section class="ffb__test-section" aria-labelledby="ffb-start-values">
                    <p class="ffb__label" id="ffb-start-values">{{ __('flow-builder::flow.test.starting_values') }}</p>
                    @if ($flowDefinition->dryRunLoadLabel() !== null)
                        <div data-testid="flow-test-source">{{ $this->flowTestSourceForm }}</div>
                    @endif
                    @if (is_array($record))
                        <div class="ffb__test-record" data-testid="flow-test-record">
                            <p class="ffb__test-record-label">{{ $record['label'] }}</p>
                            @if ($record['note'] !== null)
                                <p class="ffb__help" data-testid="flow-test-record-note">{{ $record['note'] }}</p>
                            @endif
                            @if ($record['details'] !== [])
                                <dl class="ffb__test-details">
                                    @foreach ($record['details'] as $label => $value)
                                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                                    @endforeach
                                </dl>
                            @endif
                            <x-filament::link tag="button" size="sm" color="gray" wire:click="flowTestUnload" data-testid="flow-test-unload">
                                {{ __('flow-builder::flow.test.unload') }}
                            </x-filament::link>
                        </div>
                    @endif
                    {{ $this->flowTestForm }}
                </section>

                <section class="ffb__test-section" aria-labelledby="ffb-run-log">
                    <p class="ffb__label" id="ffb-run-log">{{ __('flow-builder::flow.test.log') }}</p>
                    @if ($log === [])
                        <p class="ffb__help">{{ __('flow-builder::flow.test.log_empty') }}</p>
                    @else
                        <ol class="ffb__log" data-testid="flow-test-log">
                            @foreach ($log as $row)
                                <li @class(['ffb__log-row', 'is-test-'.str_replace('_', '-', $row['state']), 'is-focused' => $this->flowTestFocus === $row['id']]) data-testid="flow-log-{{ $row['id'] }}" data-test-state="{{ $row['state'] }}" @if ($row['source'] !== null) data-source="{{ $row['source'] }}" @endif>
                                    <button type="button" class="ffb__log-head" wire:click="flowTestFocusStep({{ \Illuminate\Support\Js::from($row['id']) }})">
                                        <span class="ffb__log-number">{{ $row['number'] }}</span>
                                        <span class="ffb__log-name">{{ $row['name'] }}</span>
                                        <span class="ffb__test-state">{{ __('flow-builder::flow.test.states.'.$row['state']) }}</span>
                                    </button>
                                    @if ($row['outcome'] !== null)
                                        <p class="ffb__log-line">
                                            <span class="ffb__log-key">{{ __('flow-builder::flow.test.decision') }}</span>
                                            {{ $row['outcome'] }}
                                            @if ($row['source'] !== null)
                                                <span @class(['ffb__source', 'ffb__source--'.$row['source']])>{{ __('flow-builder::flow.test.sources.'.$row['source']) }}</span>
                                            @endif
                                        </p>
                                    @endif
                                    @foreach ($row['input'] as $label => $value)
                                        <p class="ffb__log-line"><span class="ffb__log-key">{{ $label }}</span> {{ $value }}</p>
                                    @endforeach
                                    @if ($row['why'] !== null)
                                        <p class="ffb__log-line ffb__log-why"><span class="ffb__log-key">{{ __('flow-builder::flow.test.why') }}</span> {{ $row['why'] }}</p>
                                    @endif
                                    @foreach ($row['effects'] as $effect)
                                        <p class="ffb__log-line ffb__log-effect">{{ $effect }}</p>
                                    @endforeach
                                    @if ($row['options'] !== [] && ! $row['locked'])
                                        <x-filament::dropdown placement="bottom-start">
                                            <x-slot name="trigger">
                                                <x-filament::link tag="button" size="sm" icon="heroicon-m-arrow-uturn-right" data-testid="flow-log-override-{{ $row['id'] }}">
                                                    {{ __('flow-builder::flow.test.override') }}
                                                </x-filament::link>
                                            </x-slot>
                                            <x-filament::dropdown.list>
                                                @foreach ($row['options'] as $key => $label)
                                                    <x-filament::dropdown.list.item
                                                        wire:click="flowTestDecide({{ \Illuminate\Support\Js::from($row['id']) }}, {{ \Illuminate\Support\Js::from((string) $key) }})"
                                                        :disabled="$row['outcome_key'] === (string) $key"
                                                        data-testid="flow-log-override-{{ $row['id'] }}-{{ $key }}"
                                                    >
                                                        {{ $label }}
                                                    </x-filament::dropdown.list.item>
                                                @endforeach
                                            </x-filament::dropdown.list>
                                        </x-filament::dropdown>
                                    @elseif ($row['locked'] && $row['options'] !== [])
                                        <p class="ffb__help">{{ __('flow-builder::flow.test.locked') }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>
                <p class="ffb__help">{{ __('flow-builder::flow.test.help') }}</p>
            </div>
        @elseif ($this->flowIsReadOnly() && ($startSelected || is_array($selectedCard)))
            <p class="ffb__readonly">{{ __('flow-builder::flow.read_only') }}</p>
        @endif

        @if ($this->flowTesting)
            {{-- The test panel above replaces the settings panel. --}}
        @elseif ($startSelected)
            <p class="ffb__kind">{{ __('flow-builder::flow.start_kind') }}</p>
            <h2 class="ffb__panel-title">{{ $flowDefinition->settingsLabel() }}</h2>

            @foreach ($start['problems'] as $problem)
                <p class="ffb__problem">{{ $problem }}</p>
            @endforeach

            {{ $this->flowSettingsForm }}
        @elseif (is_array($selectedCard))
            <p class="ffb__kind">{{ $selectedCard['kind'] }}</p>
            <h2 class="ffb__panel-title">{{ $selectedCard['name'] !== '' ? $selectedCard['name'] : __('flow-builder::flow.unnamed') }}</h2>

            @foreach ($selectedCard['problems'] as $problem)
                <p class="ffb__problem">{{ $problem }}</p>
            @endforeach

            {{ $this->flowStepForm }}

            @if ($selectedCard['outcomes'] !== [])
                <div class="ffb__outcomes-panel">
                    <p class="ffb__label">{{ __('flow-builder::flow.panel.outcomes') }}</p>
                    @foreach ($selectedCard['outcomes'] as $outcome)
                        <p class="ffb__out"><span class="ffb__tone ffb__tone--{{ $outcome['tone'] }}">{{ $outcome['label'] }}</span></p>
                    @endforeach
                </div>
            @endif

            @unless ($this->flowIsReadOnly())
                <x-filament::button
                    color="danger"
                    outlined
                    size="sm"
                    icon="heroicon-m-trash"
                    wire:click="removeFlowStep({{ \Illuminate\Support\Js::from($selectedCard['id']) }})"
                    wire:confirm="{{ __('flow-builder::flow.remove_confirm') }}"
                    data-testid="flow-remove"
                >
                    {{ __('flow-builder::flow.remove') }}
                </x-filament::button>
            @endunless
        @else
            <p class="ffb__help">{{ $this->flowIsReadOnly() ? __('flow-builder::flow.read_only') : __('flow-builder::flow.panel.empty') }}</p>
        @endif
    </aside>

</div>
