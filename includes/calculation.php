<?php
/**
 * Calculation Engine — tokenizer, parser, and evaluator (mirrors frontend TS).
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Evaluate a formula string against field values.
 *
 * @param string $formula Formula string with {field_id} references.
 * @param array  $values  Map of field_id => value.
 * @return float|null Result or null if any referenced field is empty.
 */
/**
 * @param string                $formula Formula string.
 * @param array<string, mixed> $values  Field values.
 * @return float|null
 */
function gorilla_forms_calculate(string $formula, array $values) {
    try {
        $tokens = gorilla_forms_calc_tokenize($formula);
        $parser = new GorillaForms_Calc_Parser($tokens);
        $ast    = $parser->parse();
        return gorilla_forms_calc_evaluate($ast, $values);
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Extract all field IDs referenced in a formula.
 *
 * @param string $formula Formula string.
 * @return string[] Array of field IDs.
 */
function gorilla_forms_calc_extract_refs(string $formula): array {
    /** @var array<int, array<int, string>> $matches */
    $matches = [];
    preg_match_all('/\{([^}]+)\}/', $formula, $matches);
    return $matches[1];
}

// ─── Tokenizer ──────────────────────────────────────────

/**
 * @return array<int, array<string, string>>
 */
function gorilla_forms_calc_tokenize(string $formula): array {
    $tokens    = [];
    $len       = strlen($formula);
    $i         = 0;
    $functions = ['round', 'ceil', 'floor', 'min', 'max', 'abs', 'sqrt', 'avg', 'sum', 'count', 'if', 'datediff'];

    while ($i < $len) {
        $ch = $formula[$i];

        // Whitespace
        if (ctype_space($ch)) {
            ++$i;
            continue;
        }

        // Field reference
        if ($ch === '{') {
            $end = strpos($formula, '}', $i);
            if ($end === false) {
                throw new Exception('Unterminated field reference');
            }
            $tokens[] = ['type' => 'FIELD_REF', 'value' => substr($formula, $i + 1, $end - $i - 1)];
            $i        = $end + 1;
            continue;
        }

        // String literal
        if ($ch === '"') {
            $end = strpos($formula, '"', $i + 1);
            if ($end === false) {
                throw new Exception('Unterminated string literal');
            }
            $tokens[] = ['type' => 'STRING', 'value' => substr($formula, $i + 1, $end - $i - 1)];
            $i        = $end + 1;
            continue;
        }

        // Number
        if (ctype_digit($ch) || ($ch === '.' && $i + 1 < $len && ctype_digit($formula[$i + 1]))) {
            $num = '';
            while ($i < $len && (ctype_digit($formula[$i]) || $formula[$i] === '.')) {
                $num .= $formula[$i];
                ++$i;
            }
            $tokens[] = ['type' => 'NUMBER', 'value' => $num];
            continue;
        }

        // Multi-char comparison
        if (in_array($ch, ['>', '<', '=', '!'], true)) {
            if ($i + 1 < $len && $formula[$i + 1] === '=') {
                $tokens[] = ['type' => 'COMPARISON', 'value' => $ch . '='];
                $i       += 2;
                continue;
            }
            if ($ch === '>' || $ch === '<') {
                $tokens[] = ['type' => 'COMPARISON', 'value' => $ch];
                ++$i;
                continue;
            }
        }

        // Operators
        if (strpos('+-*/%^', $ch) !== false) {
            $tokens[] = ['type' => 'OPERATOR', 'value' => $ch];
            ++$i;
            continue;
        }

        // Parens
        if ($ch === '(') {
            $tokens[] = ['type' => 'PAREN_OPEN', 'value' => '('];
            ++$i;
            continue; }
        if ($ch === ')') {
            $tokens[] = ['type' => 'PAREN_CLOSE', 'value' => ')'];
            ++$i;
            continue; }

        // Comma
        if ($ch === ',') {
            $tokens[] = ['type' => 'COMMA', 'value' => ','];
            ++$i;
            continue; }

        // Identifier
        if (ctype_alpha($ch) || $ch === '_') {
            $name = '';
            while ($i < $len && (ctype_alnum($formula[$i]) || $formula[$i] === '_')) {
                $name .= $formula[$i];
                ++$i;
            }
            $lower = strtolower($name);
            if (in_array($lower, $functions, true)) {
                $tokens[] = ['type' => 'FUNCTION', 'value' => $lower];
            } else {
                throw new Exception("Unknown identifier: {$name}"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
            continue;
        }

        throw new Exception("Unexpected character: {$ch}"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }

    $tokens[] = ['type' => 'EOF', 'value' => ''];
    return $tokens;
}

// ─── Parser ──────────────────────────────────────────────

// phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed
class GorillaForms_Calc_Parser {
    /** @var array<int, array<string, string>> */
    private array $tokens;
    private int $pos = 0;

    /** @param array<int, array<string, string>> $tokens */
    public function __construct(array $tokens) {
        $this->tokens = $tokens;
    }

    /** @return array<string, string> */
    private function peek(): array {
        return $this->tokens[$this->pos];
    }

    /** @return array<string, mixed> */
    private function consume(?string $expected = null): array {
        $token = $this->tokens[$this->pos];
        if ($expected !== null && $token['type'] !== $expected) {
            throw new Exception("Expected {$expected}, got {$token['type']}"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        ++$this->pos;
        return $token;
    }

    /** @return array<string, mixed> */
    public function parse(): array {
        $node = $this->parseComparison();
        if ($this->peek()['type'] !== 'EOF') {
            throw new Exception("Unexpected token: {$this->peek()['value']}"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $node;
    }

    /** @return array<string, mixed> */
    // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
    private function parseComparison(): array {
        $left = $this->parseAddition();
        while ($this->peek()['type'] === 'COMPARISON') {
            $op    = $this->consume()['value'];
            $right = $this->parseAddition();
            $left  = ['type' => 'binary', 'op' => $op, 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    /** @return array<string, mixed> */
    // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
    private function parseAddition(): array {
        $left = $this->parseMultiplication();
        while ($this->peek()['type'] === 'OPERATOR' && in_array($this->peek()['value'], ['+', '-'], true)) {
            $op    = $this->consume()['value'];
            $right = $this->parseMultiplication();
            $left  = ['type' => 'binary', 'op' => $op, 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    /** @return array<string, mixed> */
    // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
    private function parseMultiplication(): array {
        $left = $this->parseExponent();
        while ($this->peek()['type'] === 'OPERATOR' && in_array($this->peek()['value'], ['*', '/', '%'], true)) {
            $op    = $this->consume()['value'];
            $right = $this->parseExponent();
            $left  = ['type' => 'binary', 'op' => $op, 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    /** @return array<string, mixed> */
    // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
    private function parseExponent(): array {
        $base = $this->parseUnary();
        if ($this->peek()['type'] === 'OPERATOR' && $this->peek()['value'] === '^') {
            $this->consume();
            $exp = $this->parseExponent();
            return ['type' => 'binary', 'op' => '^', 'left' => $base, 'right' => $exp];
        }
        return $base;
    }

    /** @return array<string, mixed> */
    // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
    private function parseUnary(): array {
        if ($this->peek()['type'] === 'OPERATOR' && $this->peek()['value'] === '-') {
            $this->consume();
            $operand = $this->parseUnary();
            return ['type' => 'unary', 'op' => '-', 'operand' => $operand];
        }
        return $this->parsePrimary();
    }

    /** @return array<string, mixed> */
    // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
    private function parsePrimary(): array {
        $token = $this->peek();

        if ($token['type'] === 'NUMBER') {
            $this->consume();
            return ['type' => 'number', 'value' => (float) $token['value']];
        }

        if ($token['type'] === 'STRING') {
            $this->consume();
            return ['type' => 'string', 'value' => $token['value']];
        }

        if ($token['type'] === 'FIELD_REF') {
            $this->consume();
            return ['type' => 'field_ref', 'fieldId' => $token['value']];
        }

        if ($token['type'] === 'FUNCTION') {
            return $this->parseFunctionCall();
        }

        if ($token['type'] === 'PAREN_OPEN') {
            $this->consume();
            $node = $this->parseComparison();
            $this->consume('PAREN_CLOSE');
            return $node;
        }

        throw new Exception("Unexpected token: {$token['type']}"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }

    /** @return array<string, mixed> */
    // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
    private function parseFunctionCall(): array {
        $name = $this->consume('FUNCTION')['value'];
        $this->consume('PAREN_OPEN');

        $args = [];
        if ($this->peek()['type'] !== 'PAREN_CLOSE') {
            $args[] = $this->parseComparison();
            while ($this->peek()['type'] === 'COMMA') {
                $this->consume();
                $args[] = $this->parseComparison();
            }
        }

        $this->consume('PAREN_CLOSE');
        return ['type' => 'call', 'name' => $name, 'args' => $args];
    }
}

// ─── Evaluator ──────────────────────────────────────────

/**
 * @param array<string, mixed> $node   AST node.
 * @param array<string, mixed> $values Field values.
 * @return float|int|null
 */
function gorilla_forms_calc_evaluate(array $node, array $values) {
    switch ($node['type']) {
        case 'number':
            return (float) $node['value'];

        case 'string':
            return null;

        case 'field_ref':
            $val = $values[$node['fieldId']] ?? null;
            if ($val === null || $val === '') {
                return null;
            }
            return is_numeric($val) ? (float) $val : null;

        case 'unary':
            $operand = gorilla_forms_calc_evaluate($node['operand'], $values);
            if ($operand === null) {
                return null;
            }
            return $node['op'] === '-' ? -$operand : $operand;

        case 'binary':
            $left  = gorilla_forms_calc_evaluate($node['left'], $values);
            $right = gorilla_forms_calc_evaluate($node['right'], $values);

            if (in_array($node['op'], ['>', '<', '>=', '<=', '==', '!='], true)) {
                if ($left === null || $right === null) {
                    return 0;
                }
                switch ($node['op']) {
                    case '>':
                        return $left > $right ? 1 : 0;
                    case '<':
                        return $left < $right ? 1 : 0;
                    case '>=':
                        return $left >= $right ? 1 : 0;
                    case '<=':
                        return $left <= $right ? 1 : 0;
                    case '==':
                        // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Intentional loose comparison for numeric calculator equality.
                        return $left == $right ? 1 : 0;
                    case '!=':
                        // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Intentional loose comparison for numeric calculator inequality.
                        return $left != $right ? 1 : 0;
                }
            }

            if ($left === null || $right === null) {
                return null;
            }

            switch ($node['op']) {
                case '+':
                    return $left + $right;
                case '-':
                    return $left - $right;
                case '*':
                    return $left * $right;
                case '/':
                    // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Float-to-int zero check requires loose comparison.
                    return $right == 0 ? null : $left / $right;
                case '%':
                    // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Float-to-int zero check requires loose comparison.
                    return $right == 0 ? null : fmod($left, $right);
                case '^':
                    // Prevent overflow from excessively large exponents
                    if (abs($right) > 100) {
                        return null;
                    }
                    $result = pow($left, $right);
                    return is_finite($result) ? $result : null;
                default:
                    return null;
            }

        case 'call':
            return gorilla_forms_calc_evaluate_function($node['name'], $node['args'], $values);
    }

    return null;
}

/**
 * @param string               $name   Function name.
 * @param array<int, array<string, mixed>> $args AST argument nodes.
 * @param array<string, mixed> $values Field values.
 * @return float|int|null
 */
function gorilla_forms_calc_evaluate_function(string $name, array $args, array $values) {
    $eval_args = function () use ($args, $values) {
        return array_map(function ($a) use ($values) {
            return gorilla_forms_calc_evaluate($a, $values);
        }, $args);
    };

    $non_null = function ($nums) {
        return array_values(array_filter($nums, function ($n) {
            return $n !== null;
        }));
    };

    switch ($name) {
        case 'round':
            $vals = $eval_args();
            $val  = $vals[0] ?? null;
            if ($val === null) {
                return null;
            }
            $decimals = isset($vals[1]) ? (int) $vals[1] : 0;
            return round($val, $decimals);

        case 'ceil':
            $vals = $eval_args();
            return ($vals[0] ?? null) !== null ? ceil($vals[0]) : null;

        case 'floor':
            $vals = $eval_args();
            return ($vals[0] ?? null) !== null ? floor($vals[0]) : null;

        case 'abs':
            $vals = $eval_args();
            return ($vals[0] ?? null) !== null ? abs($vals[0]) : null;

        case 'sqrt':
            $vals = $eval_args();
            $val  = $vals[0] ?? null;
            return ($val !== null && $val >= 0) ? sqrt($val) : null;

        case 'min':
            $nums = $non_null($eval_args());
            return empty($nums) ? null : min($nums);

        case 'max':
            $nums = $non_null($eval_args());
            return empty($nums) ? null : max($nums);

        case 'sum':
            $nums = $non_null($eval_args());
            return empty($nums) ? null : array_sum($nums);

        case 'avg':
            $nums = $non_null($eval_args());
            return empty($nums) ? null : array_sum($nums) / count($nums);

        case 'count':
            return count($non_null($eval_args()));

        case 'if':
            if (count($args) < 3) {
                throw new Exception('if() requires 3 arguments');
            }
            $condition = gorilla_forms_calc_evaluate($args[0], $values);
            if ($condition === null) {
                return null;
            }
            // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Float-to-int zero check requires loose comparison.
            return $condition != 0
                ? gorilla_forms_calc_evaluate($args[1], $values)
                : gorilla_forms_calc_evaluate($args[2], $values);

        case 'datediff':
            if (count($args) < 3) {
                throw new Exception('datediff() requires 3 arguments');
            }
            $d1   = $args[0]['type'] === 'field_ref' ? ($values[$args[0]['fieldId']] ?? null) : null;
            $d2   = $args[1]['type'] === 'field_ref' ? ($values[$args[1]['fieldId']] ?? null) : null;
            $unit = $args[2]['type'] === 'string' ? $args[2]['value'] : 'days';

            if (!$d1 || !$d2) {
                return null;
            }

            $date1 = strtotime($d1);
            $date2 = strtotime($d2);

            if ($date1 === false || $date2 === false) {
                return null;
            }

            switch ($unit) {
                case 'days':
                    return (int) floor(($date2 - $date1) / 86400);
                case 'months':
                    $y = (int) gmdate('Y', $date2) - (int) gmdate('Y', $date1);
                    $m = (int) gmdate('m', $date2) - (int) gmdate('m', $date1);
                    return $y * 12 + $m;
                case 'years':
                    return (int) gmdate('Y', $date2) - (int) gmdate('Y', $date1);
                default:
                    return (int) floor(($date2 - $date1) / 86400);
            }

        default:
            throw new Exception("Unknown function: {$name}"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }
}
