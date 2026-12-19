<?php

namespace App\Services\Reconciliation;

class BankCandidateAssignment
{
    public const VERSION = 1;

    /** Assign each available GL line to at most one transaction. Each list is ranked by existing evidence. */
    public function plan(array $choices): array
    {
        $lineUses = [];
        foreach ($choices as $lines) {
            foreach ($lines as $line) {
                $lineUses[$line] = ($lineUses[$line] ?? 0) + 1;
            }
        }

        uasort($choices, fn (array $left, array $right) => count($left) <=> count($right));
        $owners = $assignments = [];
        foreach (array_keys($choices) as $transaction) {
            if (count($assignments) === count($lineUses)) {
                break;
            }

            $queue = [$transaction];
            $visited = [$transaction => true];
            $parents = [];
            for ($position = 0; isset($queue[$position]); $position++) {
                $current = $queue[$position];
                foreach ($choices[$current] as $line) {
                    if (isset($parents[$line])) {
                        continue;
                    }
                    $parents[$line] = $current;
                    $owner = $owners[$line] ?? null;
                    if ($owner === null) {
                        // A free line lets us move earlier assignments along this path.
                        for ($key = $line; $key !== null; $key = $previous) {
                            $member = $parents[$key];
                            $previous = $assignments[$member] ?? null;
                            $assignments[$member] = $key;
                            $owners[$key] = $member;
                        }

                        break 2;
                    }
                    if (! isset($visited[$owner])) {
                        $queue[] = $owner;
                        $visited[$owner] = true;
                    }
                }
            }
        }

        return ['assignments' => $assignments, 'line_uses' => $lineUses];
    }
}
