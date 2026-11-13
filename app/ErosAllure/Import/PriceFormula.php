<?php

namespace App\ErosAllure\Import;

use Illuminate\Validation\ValidationException;

class PriceFormula
{
    /**
     * Evaluate bounded arithmetic without executing user supplied code.
     */
    public function calculate(string $formula, array $values, string $rounding = 'cent'): float
    {
        $expression = preg_replace('/\s+/', '', strtolower($formula));

        if (strlen($expression) > 200) {
            $this->invalid();
        }

        preg_match_all('/(?:\d+(?:\.\d+)?|\.\d+)|[a-z]+|[()+*\/-]/', $expression, $matches);
        $tokens = $matches[0];

        if (implode('', $tokens) !== $expression || ! $tokens) {
            $this->invalid();
        }

        $position = 0;
        $result = $this->expression($tokens, $position, $values);

        if ($position !== count($tokens) || ! is_finite($result)) {
            $this->invalid();
        }

        $result = $rounding === '99' ? ceil($result - 0.99) + 0.99 : round($result, 2);

        if ($result <= 0 || $result > 99999999) {
            $this->invalid();
        }

        return round($result, 2);
    }

    /**
     * Parse additions and subtractions.
     */
    protected function expression(array $tokens, int &$position, array $values): float
    {
        $value = $this->term($tokens, $position, $values);

        while (in_array($tokens[$position] ?? null, ['+', '-'], true)) {
            $operator = $tokens[$position++];
            $right = $this->term($tokens, $position, $values);
            $value = $operator === '+' ? $value + $right : $value - $right;
        }

        return $value;
    }

    /**
     * Parse multiplication and division.
     */
    protected function term(array $tokens, int &$position, array $values): float
    {
        $value = $this->factor($tokens, $position, $values);

        while (in_array($tokens[$position] ?? null, ['*', '/'], true)) {
            $operator = $tokens[$position++];
            $right = $this->factor($tokens, $position, $values);

            if ($operator === '/' && abs($right) < 0.00000001) {
                $this->invalid();
            }

            $value = $operator === '*' ? $value * $right : $value / $right;
        }

        return $value;
    }

    /**
     * Parse numbers, named cost inputs, unary signs and parentheses.
     */
    protected function factor(array $tokens, int &$position, array $values): float
    {
        $token = $tokens[$position++] ?? null;

        if ($token === '+' || $token === '-') {
            return ($token === '-' ? -1 : 1) * $this->factor($tokens, $position, $values);
        }

        if ($token === '(') {
            $value = $this->expression($tokens, $position, $values);

            if (($tokens[$position++] ?? null) !== ')') {
                $this->invalid();
            }

            return $value;
        }

        if (is_numeric($token)) {
            return (float) $token;
        }

        if (in_array($token, ['cost', 'shipping', 'rate'], true) && isset($values[$token])) {
            return (float) $values[$token];
        }

        $this->invalid();
    }

    /**
     * Return an actionable validation error for unsafe or invalid formulas.
     */
    protected function invalid(): never
    {
        throw ValidationException::withMessages(['formula' => trans('erosallure-import.invalid-formula')]);
    }
}
