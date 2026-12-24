<?php

namespace App\Services\Income;

use App\Models\IncomeAnswer;
use App\Models\User;

/**
 * Asks "is this your income?" about a statement's credits. A salary is; a
 * friend paying back a loan, or money held for someone, isn't. Nothing
 * counts as income until the user says so: a credit they haven't answered
 * for is imported as neutral, kind `unconfirmed`.
 *
 * Credits from one sender are asked about once, and the answer is
 * remembered for the next statement.
 */
class MoneyInReview
{
    /** Words that suggest an answer. Only ever shown, never applied. */
    private const SUGGESTIONS = [
        'loan' => ['loan', 'repayment', 'repaid', 'paid back', 'payback'],
        'income' => ['salary', 'payroll', 'wages', 'interest', 'dividend', 'dividends'],
    ];

    /**
     * Groups the credits by sender, with the answer each will be saved with:
     * the one sent, else the one remembered, else null (not answered yet).
     *
     * @param  list<array<string, mixed>>  $rows  parsed rows with `line` and `duplicate`
     * @param  array<string, string>  $sent  group key => answer
     * @return list<array{key: string, description: string, count: int, total: float, answer: ?string, source: ?string, suggestion: ?string, lines: list<int>}>
     */
    public function groups(User $user, array $rows, array $sent = []): array
    {
        $groups = [];
        foreach ($rows as $row) {
            if (! $this->asksAbout($row)) {
                continue;
            }
            $key = $this->groupKey($row);
            $groups[$key] ??= [
                'key' => $key,
                'description' => $row['description'],
                'count' => 0,
                'total' => 0.0,
                'answer' => null,
                'source' => null,
                'suggestion' => $this->suggestion($row['description']),
                'lines' => [],
            ];
            $groups[$key]['count']++;
            $groups[$key]['total'] = round($groups[$key]['total'] + $row['amount'], 2);
            $groups[$key]['lines'][] = $row['line'];
        }

        // Few enough senders to match here, and a statement can have more than a query takes parameters.
        $remembered = $groups === [] ? [] : IncomeAnswer::where('user_id', $user->id)->pluck('answer', 'sender')->all();
        foreach ($groups as $key => $group) {
            if (isset($sent[$key])) {
                $groups[$key] = ['answer' => $sent[$key], 'source' => 'sent'] + $group;
            } elseif (isset($remembered[$key])) {
                $groups[$key] = ['answer' => $remembered[$key], 'source' => 'remembered'] + $group;
            }
        }

        // The largest first: they change the month's income the most.
        return collect($groups)->sortByDesc('total')->values()->all();
    }

    /**
     * The rows as they'll be saved: a credit that isn't confirmed income
     * becomes neutral.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $groups  from groups()
     * @return list<array<string, mixed>>
     */
    public function apply(array $rows, array $groups): array
    {
        $answers = array_column($groups, 'answer', 'key');

        return array_map(function (array $row) use ($answers) {
            if (! $this->asksAbout($row)) {
                return $row;
            }
            $answer = $answers[$this->groupKey($row)] ?? null;

            return $answer === 'income' ? $row : [
                'type' => 'neutral',
                'neutral_kind' => $answer ?? 'unconfirmed',
                'category' => null,
            ] + $row;
        }, $rows);
    }

    /**
     * Keeps the answers for the senders they name. A credit whose
     * description names nobody is answered for on its own, each time.
     *
     * @param  array<string, string>  $answers  sender => answer
     */
    public function remember(User $user, array $answers): void
    {
        foreach ($answers as $sender => $answer) {
            IncomeAnswer::updateOrCreate(['user_id' => $user->id, 'sender' => $sender], ['answer' => $answer]);
        }
    }

    /** @param  array<string, mixed>  $row */
    private function asksAbout(array $row): bool
    {
        return ($row['ok'] ?? false) && $row['type'] === 'income' && ! ($row['duplicate'] ?? false);
    }

    /** @param  array<string, mixed>  $row */
    private function groupKey(array $row): string
    {
        return MoneyInSender::key($row['description']) ?? 'line:'.$row['line'];
    }

    private function suggestion(string $description): ?string
    {
        $text = ' '.trim(preg_replace('/[^\p{L}]+/u', ' ', mb_strtolower($description))).' ';
        foreach (self::SUGGESTIONS as $answer => $phrases) {
            foreach ($phrases as $phrase) {
                if (str_contains($text, " {$phrase} ")) {
                    return $answer;
                }
            }
        }

        return null;
    }
}
