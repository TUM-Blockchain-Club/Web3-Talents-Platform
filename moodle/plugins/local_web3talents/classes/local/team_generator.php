<?php
namespace local_web3talents\local;

/** Pure, best-effort team allocation. No persistence, enrolments or notifications. */
class team_generator {
    public static function pair_key(int $a, int $b): string {
        return min($a, $b) . ':' . max($a, $b);
    }

    public static function score(array $groups, array $history): int {
        $cost = 0;
        foreach ($groups as $members) {
            foreach ($members as $i => $a) {
                foreach (array_slice($members, $i + 1) as $b) {
                    $cost += $history[self::pair_key($a, $b)] ?? 0;
                }
            }
        }
        return $cost;
    }

    /** Prefer triples, with a final pair or four instead of a singleton. */
    public static function sizes(int $count): array {
        if ($count < 2) { throw new \InvalidArgumentException('At least two participants are needed.'); }
        $sizes = array_fill(0, intdiv($count, 3), 3);
        if ($count % 3 === 1) {
            $sizes[count($sizes) - 1] = 4;
        } else if ($count % 3 === 2) {
            $sizes[] = 2;
        }
        return $sizes;
    }

    /** Multiple random starts minimise repeated pairs across all previous team sets. */
    public static function generate(array $ids, array $history): array {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $sizes = self::sizes(count($ids));
        $best = [];
        $bestcost = PHP_INT_MAX;
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $pool = $ids;
            shuffle($pool);
            $groups = [];
            foreach ($sizes as $size) {
                $members = [array_pop($pool)];
                while (count($members) < $size) {
                    $choice = null;
                    $cost = PHP_INT_MAX;
                    foreach ($pool as $key => $candidate) {
                        $candidatecost = 0;
                        foreach ($members as $member) {
                            $candidatecost += $history[self::pair_key($member, $candidate)] ?? 0;
                        }
                        if ($candidatecost < $cost) { $choice = $key; $cost = $candidatecost; }
                    }
                    $members[] = $pool[$choice];
                    unset($pool[$choice]);
                }
                $pool = array_values($pool);
                $groups[] = $members;
            }
            $cost = self::score($groups, $history);
            if ($cost < $bestcost) { $best = $groups; $bestcost = $cost; }
            if ($cost === 0) { break; }
        }
        return $best;
    }
}
