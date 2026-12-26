@php
    $question = $round->question;
    $revealed = $round->isRevealed();
    $answersByChoice = $answers->groupBy('choice');
    $strip = $revealed ? $leaderboard : $players;
    $canAnswer = ! $revealed && $myAnswer === null;
    $cue = ($myAnswer?->is_correct ?? false) ? 'correct' : 'wrong';
@endphp

<div
    wire:key="round-{{ $round->id }}"
    x-data="roundClock({ startsAt: {{ $round->started_at?->getTimestampMs() ?? 0 }}, endsAt: {{ $round->ends_at?->getTimestampMs() ?? 0 }}, serverNow: {{ now()->getTimestampMs() }}, totalMs: {{ $room->seconds_per_question * 1000 }}, closed: @js($revealed) })"
    class="flex flex-col gap-5"
>
    <div class="flex items-center justify-between gap-3">
        <flux:badge>{{ __('Round :current of :total', ['current' => $room->current_round, 'total' => $room->total_rounds]) }}</flux:badge>
        <flux:badge color="zinc">{{ $question->category->name }}</flux:badge>
    </div>

    {{-- Shown until the server start moment, on every device at once. --}}
    <flux:card x-show="!started" class="flex flex-col items-center gap-3 rounded-3xl py-10 text-center">
        <h2 class="font-display text-xl font-bold text-ink-muted">{{ __('Get ready…') }}</h2>
        <span class="font-display text-8xl font-extrabold tabular-nums text-neon-cyan glow-text motion-safe:animate-pulse-glow" x-text="startsIn" aria-live="polite"></span>
    </flux:card>

    <div x-show="started" x-cloak class="flex flex-col gap-5">
        <flux:card class="flex items-start gap-4 rounded-3xl">
            <h2 class="flex-1 font-display text-2xl font-bold text-balance sm:text-3xl">{{ $question->text }}</h2>

            @unless ($revealed)
                <x-game.timer-ring class="shrink-0" />
            @endunless
        </flux:card>

        {{--
            The pad marks the tapped tile (with its tick) at once and locks the others. The
            answer call skips the render while the round stays open, so the pad keeps the pick
            the server confirmed and unlocks if the server rejected it. Any later render shows
            the server's state (selected / correct / wrong / dim) and re-initialises the pad.
            Alpine toggles `tile-picking` (never `tile-picked`) so its clean-up cannot strip
            the server's class.
        --}}
        <div class="grid gap-3 sm:grid-cols-2" x-data="answerPad({ open: @js($canAnswer) })">
            @foreach ($round->displayedAnswers() as $index => $text)
                @php
                    $isCorrect = $question->isCorrect($index);
                    $isMine = $myAnswer?->choice === $index;
                    $state = match (true) {
                        $revealed && $isCorrect => 'correct',
                        $revealed && $isMine => 'wrong',
                        $revealed => 'dim',
                        $isMine => 'selected',
                        default => 'idle',
                    };
                    $pickedBy = $revealed
                        ? $answersByChoice->get($index, collect())
                            ->map(fn ($answer) => $players->firstWhere('id', $answer->player_id))
                            ->filter()
                            ->values()
                        : null;
                @endphp

                <x-game.answer-tile
                    wire:key="answer-{{ $round->id }}-{{ $index }}"
                    :position="$loop->index"
                    :choice="$index"
                    :text="$text"
                    :state="$state"
                    :picked-by="$pickedBy"
                    :disabled="! $canAnswer"
                    x-on:click="pick({{ $index }})"
                    x-bind:class="picked === {{ $index }} && 'tile-picking'"
                    x-bind:disabled="! open || picked !== null"
                />
            @endforeach
        </div>

        @if ($revealed && $question->explanation !== '')
            <flux:card class="flex items-start gap-3 rounded-3xl" data-test="explanation">
                <flux:icon.light-bulb class="size-6 shrink-0 text-neon-amber" />

                <div class="flex min-w-0 flex-col gap-1">
                    <p>{{ $question->explanation }}</p>

                    <p class="text-sm text-ink-muted">
                        {{ __('Source:') }}
                        <a href="{{ $question->source_url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 font-medium underline underline-offset-4 hover:text-ink">
                            {{ $question->source_name }}
                            <flux:icon.arrow-top-right-on-square variant="micro" class="size-3.5" />
                        </a>
                    </p>
                </div>
            </flux:card>
        @endif

        <flux:card class="flex flex-col gap-3 rounded-3xl">
            <h3 class="font-display text-base font-bold">{{ $revealed ? __('Scores') : __('Who has answered') }}</h3>

            @if ($revealed)
                <ol class="flex flex-col gap-2">
                    @foreach ($strip as $rank => $member)
                        @php
                            $memberAnswer = $answers->get($member->id);
                        @endphp

                        <li wire:key="strip-{{ $member->id }}" class="flex items-center gap-3">
                            <span class="w-5 text-center font-display text-sm font-bold text-ink-muted">{{ $rank + 1 }}</span>
                            <x-game.player-avatar :player="$member" size="xs" />

                            <span class="flex-1 truncate">
                                {{ $member->name }}
                                @if ($member->is($player))
                                    <span class="text-ink-muted">({{ __('you') }})</span>
                                @endif
                            </span>

                            @if ($memberAnswer?->elapsed_ms !== null)
                                <span class="text-xs text-ink-muted tabular-nums">{{ __(':seconds s', ['seconds' => number_format($memberAnswer->elapsed_ms / 1000, 1)]) }}</span>
                            @endif

                            @if ($memberAnswer?->points)
                                <span class="font-display text-sm font-bold text-win motion-safe:animate-score-pop">+{{ $memberAnswer->points }}</span>
                            @endif

                            <span class="w-14 text-end font-display font-bold tabular-nums">{{ $member->score }}</span>
                        </li>
                    @endforeach
                </ol>
            @else
                {{--
                    The server renders who had answered at that moment (`data-answered`); the
                    PlayerAnswered broadcasts mark the rest in the browser, without a render.
                --}}
                <ul
                    class="flex flex-wrap gap-3"
                    x-data="answerStrip({ channel: @js(\App\Events\RoomUpdated::channelName($room->code)), roundId: {{ $round->id }}, answered: @js($answers->keys()->values()) })"
                >
                    @foreach ($strip as $member)
                        <li
                            wire:key="strip-{{ $member->id }}"
                            @if ($answers->has($member->id)) data-answered="true" @endif
                            x-bind:data-answered="has({{ $member->id }})"
                            class="group flex w-16 flex-col items-center gap-1 text-center"
                        >
                            <span class="relative">
                                <x-game.player-avatar
                                    :player="$member"
                                    size="md"
                                    class="opacity-40 [--glow:var(--player-color)] group-data-answered:opacity-100 group-data-answered:glow"
                                />

                                <span class="absolute -right-1 -bottom-1 hidden size-5 items-center justify-center rounded-full bg-win text-night-950 ring-2 ring-night-800 group-data-answered:flex">
                                    <flux:icon.check class="size-3" variant="micro" />
                                </span>
                            </span>

                            <span class="max-w-full truncate text-xs font-medium">{{ $member->name }}</span>

                            <span class="hidden text-[10px] font-semibold text-win group-data-answered:inline">{{ __('Answered') }}</span>
                            <span class="text-[10px] text-ink-muted group-data-answered:hidden">{{ $member->is_connected ? __('Thinking…') : __('Away') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </flux:card>

        @if ($revealed)
            {{-- Inserted once per reveal, so x-init plays the cue exactly once on every client. --}}
            <span hidden wire:key="cue-{{ $round->id }}" data-sound-cue="{{ $cue }}" x-data x-init="$store.sound.play('{{ $cue }}')"></span>

            @if ($isAdmin)
                <flux:button
                    wire:click="nextRound"
                    x-data="advanceButton({ waitMs: {{ $round->millisecondsUntilAdvance() }} })"
                    x-bind:disabled="waiting"
                    x-bind:data-flux-loading="waiting"
                    x-on:click="$store.sound.play('click')"
                    variant="primary"
                    class="w-full"
                    icon-trailing="arrow-right"
                    data-test="next-button"
                >
                    {{ $room->isLastRound() ? __('Show final results') : __('Next question') }}
                </flux:button>
            @else
                <flux:text class="text-center text-sm">{{ __('Waiting for :name to continue.', ['name' => $room->admin?->name]) }}</flux:text>
            @endif
        @endif

        <div class="flex flex-col items-center gap-2">
            @if (in_array($question->id, $reportedQuestionIds, true))
                <flux:button size="xs" variant="subtle" icon="flag" disabled data-test="report-button">
                    {{ __('Reported') }}
                </flux:button>
            @else
                <flux:tooltip :content="__('Is the question or its answer wrong? Let us know.')">
                    <flux:button wire:click="reportQuestion" size="xs" variant="subtle" icon="flag" data-test="report-button">
                        {{ __('Report question') }}
                    </flux:button>
                </flux:tooltip>
            @endif

            @if ($room->question_source === \App\Enums\QuestionSource::OpenTdb)
                <flux:text class="text-center text-xs">{{ __('Questions from the Open Trivia Database (CC BY-SA 4.0).') }}</flux:text>
            @endif
        </div>
    </div>
</div>
