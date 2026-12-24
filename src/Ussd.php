<?php

namespace Speso\Ussd;

use Closure;
use DateInterval;
use DateTimeInterface;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use ReflectionClass;
use Speso\Ussd\Attributes\Back;
use Speso\Ussd\Attributes\Paginate;
use Speso\Ussd\Attributes\Terminate;
use Speso\Ussd\Attributes\Transition;
use Speso\Ussd\Attributes\Truncate;
use Speso\Ussd\Contracts\Action;
use Speso\Ussd\Contracts\ContinueState;
use Speso\Ussd\Contracts\ExceptionHandler;
use Speso\Ussd\Contracts\InitialAction;
use Speso\Ussd\Contracts\InitialState;
use Speso\Ussd\Contracts\Response;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Events\SessionTerminated;
use Speso\Ussd\Events\StateEntered;
use Speso\Ussd\Exceptions\ActiveStateNotFoundException;
use Speso\Ussd\Exceptions\InvalidContinueStateException;
use Speso\Ussd\Exceptions\InvalidStateException;
use Speso\Ussd\Exceptions\NextStateNotFoundException;
use Speso\Ussd\Exceptions\NoInitialStateProvided;
use Speso\Ussd\Support\TextSplitter;
use Speso\Ussd\Tests\PendingTest;
use Speso\Ussd\Traits\Conditionable;
use Speso\Ussd\Traits\UssdBuilder;
use Speso\Ussd\Traits\WithPagination;

class Ussd
{
    use Conditionable;
    use UssdBuilder;

    private const INIT = '__init__';
    private const HEAL = '__heal__';
    private const SPUR = '__spur__';
    private const HALT = '__halt__';
    private const CURB = '__curb__';
    private const LIVE = '__live__';
    private const STACK = '__stack__';
    private const SPOTS = '__spots__';

    private Context $context;
    private ?string $storeName;
    private int $continuingMode;
    private Closure|Response $response;
    private ?ContinueState $continuingState;
    private InitialAction|InitialState $initialState;
    private null|DateInterval|DateTimeInterface|int $continuingTtl;
    private Closure|ExceptionHandler $exceptionHandler;

    public function __construct(?Context $context)
    {
        if ($context) {
            $this->context = $context;
        }

        $this->continuingMode = ContinuingMode::START;
        $this->continuingTtl = null;
        $this->continuingState = null;

        $this->storeName = null;
        $this->response = fn (string $message, bool $terminating) => [
            'message' => $message,
            'terminating' => $terminating,
        ];
        $this->exceptionHandler = fn (Exception $exception) => $exception->getMessage();
    }

    public static function build(?Context $context = null): static
    {
        return new static($context);
    }

    public static function test(
        InitialAction|InitialState|string $initialState,
        int $continuingMode = ContinuingMode::START,
        null|DateInterval|DateTimeInterface|int $continuingTtl = null,
        null|ContinueState|string $continuingState = null
    ): PendingTest {
        return new PendingTest($initialState, $continuingMode, $continuingTtl, $continuingState);
    }

    public function run(): mixed
    {
        try {
            [$message, $terminating] = $this->operate();
        } catch (Exception $exception) {
            [$message, $terminating] = $this->bail($exception);
        }

        if ($terminating) {
            Event::dispatch(new SessionTerminated($this->context));
        }

        try {
            $this->refreshContinuing($terminating);
        } catch (Exception $exception) {
            report($exception);
        }

        return $this->response instanceof Response
            ? ($this->response)->respond($message, $terminating)
            : ($this->response)($message, $terminating);
    }

    private function refreshContinuing(bool $terminating): void
    {
        if (ContinuingMode::START === $this->continuingMode) {
            return;
        }

        $record = new Record($this->storeName, $this->context->uid(), $this->context->gid());

        if ($terminating) {
            $record->forget(static::SPUR, true);

            return;
        }

        if ($spur = $record->get(static::SPUR, public: true)) {
            $record->set(static::SPUR, $spur, $this->continuingTtl, true);
        }
    }

    /** @return array{0: string, 1: bool} */
    private function operate(): array
    {
        App::instance(Context::class, $this->context);
        App::instance($this->context::class, $this->context);

        $record = new Record($this->storeName, $this->context->uid(), $this->context->gid());

        $resuming = $this->resume($record);

        if ($rid = $record->get(static::HEAL)) {
            $this->remember($record, [static::HEAL => $rid, static::CURB => true]);

            $record = new Record($this->storeName, $rid, $this->context->gid());
        }

        App::instance($record::class, $record);

        App::setLocale($record->locale() ?? App::make('ussd.locale'));

        if ($record->has(static::INIT)) {
            $nextState = $record->get(static::LIVE);

            throw_unless(
                $nextState,
                ActiveStateNotFoundException::class
            );

            // The input that resumes a session was never meant as an answer to its last screen.
            if (!$resuming) {
                $currentState = $nextState;

                [$nextState, $forward] = $this->next(App::make($currentState));

                $nextState = $this->actionable($nextState);

                // An action may show the same screen again, which is not a move.
                if ($forward && $nextState !== $currentState) {
                    $this->pushBackState($record, $currentState);
                    $record->forget($this->stateKey($nextState, 'limit'));
                }
            }

            $this->keepAlive($record, $nextState);
        } elseif (ContinuingMode::CONFIRM === $this->continuingMode && !$rid && !$record->has(static::CURB) && $record->has(static::SPUR, true)) {
            $nextState = $this->continuingState::class;

            $this->remember($record, [static::HALT => true]);
        } else {
            throw_unless(
                isset($this->initialState),
                NoInitialStateProvided::class
            );

            $nextState = $this->initialState::class;

            $nextState = $this->actionable($nextState);

            $this->keepAlive($record, $nextState);

            if (ContinuingMode::START !== $this->continuingMode) {
                $record->set(static::SPUR, $rid ?? $this->context->uid(), $this->continuingTtl, true);
            }
        }

        App::setLocale($record->locale() ?? App::make('ussd.locale'));

        $state = App::make($nextState);

        /** @var Menu */ $menu = App::call([$state, 'render']);

        Event::dispatch(new StateEntered($state::class, $this->context));

        [$content, $more] = $this->limit($state, $menu);

        return [trim($content), $this->terminating($state, $more)];
    }

    private function resume(Record $record): bool
    {
        if (ContinuingMode::START === $this->continuingMode) {
            return false;
        }

        // A session that already has its own screen is being answered, not resumed.
        if ($record->has(static::INIT)) {
            return false;
        }

        $spur = $record->get(static::SPUR, public: true);

        if (!$spur) {
            return false;
        }

        if (ContinuingMode::CONTINUE === $this->continuingMode) {
            if ($record->has(static::CURB)) {
                return false;
            }

            $this->remember($record, [static::HEAL => $spur, static::CURB => true]);

            return true;
        }

        if (!$record->has(static::HALT)) {
            return false;
        }

        throw_unless(
            $this->continuingState instanceof ContinueState,
            InvalidContinueStateException::class,
            isset($this->continuingState) ? $this->continuingState::class : null
        );

        $record->forget(static::HALT);
        $this->remember($record, [static::CURB => true]);

        if (!$this->continuingState->confirm()->decide($this->context->input())) {
            return false;
        }

        $this->remember($record, [static::HEAL => $spur]);

        return true;
    }

    /** Every answer restarts the clock on the whole session, not only on the values that changed. */
    private function keepAlive(Record $record, string $state): void
    {
        $values = [static::LIVE => $state, static::INIT => true];

        foreach ([static::STACK, static::SPOTS, ...$record->get(static::SPOTS, [])] as $key) {
            if ($record->has($key)) {
                $values[$key] = $record->get($key);
            }
        }

        $this->remember($record, $values);

        if ($locale = $record->locale()) {
            $record->setLocale($locale, $this->lifetime());
        }
    }

    private function remember(Record $record, array $values): void
    {
        $record->setMany($values, $this->lifetime());
    }

    /** The page of a list or the part of a long text, listed so that later screens keep it alive too. */
    private function rememberSpot(Record $record, string $key, int $value): void
    {
        $spots = [...$record->get(static::SPOTS, []), $key];

        $this->remember($record, [$key => $value, static::SPOTS => array_values(array_unique($spots))]);
    }

    /** A session has to outlive its own lifetime when a redial may still resume it. */
    private function lifetime(): ?int
    {
        $sessionTtl = config('ussd.session_ttl');

        if (null === $sessionTtl) {
            return null;
        }

        if (ContinuingMode::START === $this->continuingMode || null === $this->continuingTtl) {
            return (int) $sessionTtl;
        }

        return max((int) $sessionTtl, $this->seconds($this->continuingTtl));
    }

    private function seconds(DateInterval|DateTimeInterface|int $ttl): int
    {
        if (is_int($ttl)) {
            return $ttl;
        }

        $now = Carbon::now();
        $end = $ttl instanceof DateInterval ? $now->copy()->add($ttl) : $ttl;

        return $end->getTimestamp() - $now->getTimestamp();
    }

    private function stateKey(string $state, string $suffix): string
    {
        return Str::of($state)->replace('\\', '')->snake()->append("_{$suffix}")->__toString();
    }

    /** @return array{0: string, 1: bool} The next state or action, and whether the customer moved forward to it. */
    private function next(State $state): array
    {
        $reflected = new ReflectionClass($state);

        $attributes = $reflected->getAttributes(Truncate::class);

        foreach ($attributes as $attribute) {
            $content = (string) App::call([$state, 'render']);

            $limitContent = $attribute->newInstance();

            if (mb_strlen(trim($content)) <= $limitContent->limit) {
                continue;
            }

            if (is_array($limitContent->more)) {
                $limitContent->more = new $limitContent->more[0](...array_slice($limitContent->more, 1));
            } elseif (is_string($limitContent->more)) {
                $limitContent->more = new $limitContent->more();
            }

            if ($limitContent->more->decide($this->context->input())) {
                $items = $this->split($content, $limitContent);

                /** @var Record */ $record =  App::make(Record::class);
                $limitId = $this->stateKey($state::class, 'limit');
                $limit = min($record->get($limitId, 1), count($items));

                if (count($items) > $limit) {
                    $this->rememberSpot($record, $limitId, $limit + 1);
                } else {
                    continue;
                }

                return [$state::class, false];
            }
        }

        $attributes = $reflected->getAttributes(Paginate::class);

        foreach ($attributes as $attribute) {
            $paginate = $attribute->newInstance();

            foreach (['next', 'previous'] as $key) {
                if (is_array($paginate->{$key})) {
                    $paginate->{$key} = new $paginate->{$key}[0](...array_slice($paginate->{$key}, 1));
                } elseif (is_string($paginate->{$key})) {
                    $paginate->{$key} = new $paginate->{$key}();
                } elseif (is_null($paginate->{$key})) {
                    continue;
                }

                if ($paginate->{$key}->decide($this->context->input())) {
                    if ($this->paginates($state)) {
                        /** @var WithPagination $state */
                        /** @var Record */ $record =  App::make(Record::class);
                        $pageId = $this->stateKey($state::class, 'page');
                        $page = $state->currentPage();

                        if ('next' === $key && $state->hasNextPage()) {
                            $this->rememberSpot($record, $pageId, $page + 1);
                        } elseif ('previous' === $key && $state->hasPreviousPage()) {
                            $this->rememberSpot($record, $pageId, $page - 1);
                        } else {
                            continue;
                        }

                        $reflected = new ReflectionClass($state);

                        $attributes = $reflected->getAttributes(Truncate::class);

                        if (count($attributes) > 0) {
                            $limitId = $this->stateKey($state::class, 'limit');
                            $limit = $record->get($limitId, 1);

                            if ($limit > 1) {
                                $this->rememberSpot($record, $limitId, 1);
                            }
                        }
                    }

                    if ($paginate->callback) {
                        if (is_array($paginate->callback) && is_string($paginate->callback[0])) {
                            $paginate->callback[0] = App::make($paginate->callback[0]);
                        }

                        App::call($paginate->callback);
                    }

                    return [$state::class, false];
                }
            }
        }

        $attributes = $reflected->getAttributes(Back::class);

        foreach ($attributes as $attribute) {
            $back = $attribute->newInstance();

            if (is_array($back->match)) {
                $back->match = new $back->match[0](...array_slice($back->match, 1));
            } elseif (is_string($back->match)) {
                $back->match = new $back->match();
            }

            if ($back->match->decide($this->context->input())) {
                /** @var Record */ $record = App::make(Record::class);

                if ($previous = $this->popBackState($record)) {
                    if ($back->callback) {
                        if (is_array($back->callback) && is_string($back->callback[0])) {
                            $back->callback[0] = App::make($back->callback[0]);
                        }

                        App::call($back->callback);
                    }

                    return [$previous, false];
                }
            }
        }

        $attributes = $reflected->getAttributes(Transition::class);

        foreach ($attributes as $attribute) {
            $transition = $attribute->newInstance();

            if (is_array($transition->match)) {
                $transition->match = new $transition->match[0](...array_slice($transition->match, 1));
            } elseif (is_string($transition->match)) {
                $transition->match = new $transition->match();
            }

            if ($transition->match->decide($this->context->input())) {
                if ($transition->callback) {
                    if (is_array($transition->callback) && is_string($transition->callback[0])) {
                        $transition->callback[0] = App::make($transition->callback[0]);
                    }

                    App::call($transition->callback);
                }

                return [$transition->to, true];
            }
        }

        throw new NextStateNotFoundException($state::class);
    }

    private function paginates(State $state): bool
    {
        return in_array(WithPagination::class, class_uses_recursive($state), true);
    }

    private function pushBackState(Record $record, string $state): void
    {
        $stack = $record->get(static::STACK, []);
        $stack[] = $state;

        $this->remember($record, [static::STACK => $stack]);
    }

    private function popBackState(Record $record): ?string
    {
        $stack = $record->get(static::STACK, []);

        if ([] === $stack) {
            return null;
        }

        $previous = array_pop($stack);

        $this->remember($record, [static::STACK => $stack]);

        return $previous;
    }

    private function actionable(string $class): string
    {
        $instance = App::make($class);

        while ($instance instanceof Action) {
            $next = App::call([$instance, 'execute']);

            $instance = App::make($next);
        }

        throw_unless(
            $instance instanceof State,
            InvalidStateException::class,
            $instance::class
        );

        return $instance::class;
    }

    /** @return array{0: string, 1: bool} */
    private function limit(State $state, Menu $menu): array
    {
        $content = (string) $menu;

        $reflected = new ReflectionClass($state);

        $attributes = $reflected->getAttributes(Truncate::class);

        foreach ($attributes as $attribute) {
            $limitContent = $attribute->newInstance();

            if (mb_strlen(trim($content)) <= $limitContent->limit) {
                continue;
            }

            $items = $this->split($content, $limitContent);

            /** @var Record */ $record =  App::make(Record::class);
            $limitId = $this->stateKey($state::class, 'limit');
            $limit = min($record->get($limitId, 1), count($items));

            return [
                count($items) > $limit
                    ? sprintf("%s\n%s", $items[$limit - 1], $limitContent->end)
                    : $items[$limit - 1],
                count($items) > $limit,
            ];
        }

        return [$content, false];
    }

    /** @return string[] */
    private function split(string $content, Truncate $truncate): array
    {
        return TextSplitter::split($content, $truncate->limit - (mb_strlen($truncate->end) + 1));
    }

    private function terminating(State $state, bool $more): bool
    {
        if ($more) {
            return false;
        }

        if ($this->paginates($state)) {
            /** @var WithPagination $state */
            if ($state->hasNextPage()) {
                return false;
            }
        }

        $reflected = new ReflectionClass($state);

        $attributes = $reflected->getAttributes(Terminate::class);

        return 0 !== count($attributes);
    }

    /** @return array{0: string, 1: bool} */
    private function bail(Exception $exception): array
    {
        report($exception);

        $message = $this->exceptionHandler instanceof ExceptionHandler
            ? ($this->exceptionHandler)->handle($exception)
            : ($this->exceptionHandler)($exception);

        return [$message, true];
    }
}
