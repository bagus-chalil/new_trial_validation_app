<?php

namespace App\Services\Org;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Finds an account in the HR staff list (config org.directory, a file kept
 * outside the repository; without it nobody matches) to know its Division / Team / Part. A match must point at exactly one person;
 * a lone first name ("Fitri", "Fauzi") only counts when that person's team also
 * fits what the account already says. Anything doubtful returns null: guessing
 * wrong would hand somebody another team's rights.
 *
 * @phpstan-type Person array{0: string, 1: string, 2: string, 3: string, 4: string}
 */
class OrgDirectoryMatcher
{
    /** @var list<Person>|null */
    private ?array $people = null;

    /** @return list<Person> */
    public function people(): array
    {
        if ($this->people === null) {
            $path = (string) config('org.directory');
            $rows = is_readable($path) && is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            $this->people = is_array($rows) ? array_values($rows) : [];
        }

        return $this->people;
    }

    /**
     * @param  string|null  $department  what the account says today
     * @param  string|null  $reviewUnit  its review team today
     * @param  callable(Person): (string|null)  $teamOf  work team of a directory row
     * @return Person|null
     */
    public function find(string $name, string $email, ?string $department, ?string $reviewUnit, callable $teamOf): ?array
    {
        // Shared / demo accounts are nobody in the workbook.
        if (str_ends_with(strtolower($email), '.test')) {
            return null;
        }

        $byName = $this->tokens($name);
        $byEmail = $this->tokens(Str::before($email, '@'));

        // 1. The full name, in any order ("A B" = "B A").
        if (count($byName) > 1) {
            $same = fn (array $p) => $this->sorted($this->tokens($p[3])) === $this->sorted($byName);
            if (($hit = $this->only($same)) !== null) {
                return $hit;
            }
        }

        // 2. Two or more names that all belong to one person only.
        foreach ([$byName, $byEmail] as $tokens) {
            if (count($tokens) > 1) {
                $contains = fn (array $p) => array_diff($tokens, $this->tokens($p[3])) === [];
                if (($hit = $this->only($contains)) !== null) {
                    return $hit;
                }
            }
        }

        // 3. One name: first name, short name or the names written together,
        //    limited to people whose team fits the account.
        $joined = array_filter([implode('', $byName), implode('', $byEmail)]);
        $close = fn (array $p) => array_intersect($joined, [
            $this->tokens($p[3])[0] ?? '', implode('', $this->tokens($p[4])), implode('', $this->tokens($p[3])),
        ]) !== [];
        if (($hit = $this->only(fn (array $p) => $close($p) && $this->fits($p, $department, $reviewUnit, $teamOf))) !== null) {
            return $hit;
        }

        $anywhere = fn (array $p) => count($byName) === 1 && in_array($byName[0], $this->tokens($p[3]), true);

        return $this->only(fn (array $p) => $anywhere($p) && $this->fits($p, $department, $reviewUnit, $teamOf));
    }

    /**
     * @param  Person  $person
     * @param  callable(Person): (string|null)  $teamOf
     */
    private function fits(array $person, ?string $department, ?string $reviewUnit, callable $teamOf): bool
    {
        $dept = User::normalizeDepartment($department);
        // Accounts still say MKT for what is MKT1 / MKT2 / MKT3 now.
        if ($dept !== '' && in_array($dept, [$person[0], $person[1], rtrim($person[1], '123')], true)) {
            return true;
        }

        $team = $teamOf($person);

        return $team !== null && in_array($team, [OrgStructure::teamFromCode($dept), OrgStructure::teamFromCode($reviewUnit)], true);
    }

    /**
     * @param  callable(Person): bool  $test
     * @return Person|null the match, when there is exactly one
     */
    private function only(callable $test): ?array
    {
        $hits = array_values(array_filter($this->people(), $test));

        return count($hits) === 1 ? $hits[0] : null;
    }

    /** @return list<string> */
    private function tokens(string $value): array
    {
        $value = str_replace(["'", '’'], '', Str::lower(Str::ascii($value)));

        return array_values(array_filter(preg_split('/[^a-z]+/', $value) ?: [], fn (string $t) => strlen($t) > 1));
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string>
     */
    private function sorted(array $tokens): array
    {
        sort($tokens);

        return $tokens;
    }
}
