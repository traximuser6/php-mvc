<?php

declare(strict_types=1);

namespace Core\Validation;

/**
 * WHY: Rule-based validation returning an error bag. Rules: required, email,
 * min, max, unique. No silent coercion; data never reaches the DB unchecked.
 */
final class Validator
{
    /** @var array<string, array<int, string>> */
    private array $errors = [];

    public function __construct(
        private readonly array $data,
        private readonly ?\Core\Database\Connection $connection = null,
    ) {}

    /**
     * @param array<string, string> $rules  field => "required|email|min:3|max:255|unique:table,column"
     */
    public function validate(array $rules): bool
    {
        $this->errors = [];

        foreach ($rules as $field => $ruleString) {
            $rulesList = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $value = $this->data[$field] ?? null;

            foreach ($rulesList as $rule) {
                $rule = trim($rule);
                if ($rule === '') {
                    continue;
                }

                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);

                $this->applyRule($field, (string) $name, $param, $value);
            }
        }

        return $this->errors === [];
    }

    /** @return array<string, array<int, string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    private function applyRule(string $field, string $name, ?string $param, mixed $value): void
    {
        $label = ucfirst(str_replace('_', ' ', $field));

        switch (strtolower($name)) {
            case 'required':
                if ($value === null || $value === '' || (is_array($value) && $value === [])) {
                    $this->addError($field, "{$label} is required.");
                }
                break;

            case 'email':
                if ($value !== null && $value !== '' && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->addError($field, "{$label} must be a valid email address.");
                }
                break;

            case 'min':
                $min = (int) $param;
                if (is_string($value) && mb_strlen($value) < $min) {
                    $this->addError($field, "{$label} must be at least {$min} characters.");
                } elseif (is_numeric($value) && (float) $value < $min) {
                    $this->addError($field, "{$label} must be at least {$min}.");
                }
                break;

            case 'max':
                $max = (int) $param;
                if (is_string($value) && mb_strlen($value) > $max) {
                    $this->addError($field, "{$label} must be at most {$max} characters.");
                } elseif (is_numeric($value) && (float) $value > $max) {
                    $this->addError($field, "{$label} must be at most {$max}.");
                }
                break;

            case 'numeric':
                if ($value !== null && $value !== '' && ! is_numeric($value)) {
                    $this->addError($field, "{$label} must be numeric.");
                }
                break;

            case 'unique':
                $this->applyUnique($field, $param, $value, $label);
                break;

            default:
                // unknown rule: ignore (teaching framework)
                break;
        }
    }

    private function applyUnique(string $field, ?string $param, mixed $value, string $label): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if ($this->connection === null) {
            return; // cannot verify without DB
        }

        [$table, $column] = array_pad(explode(',', (string) $param), 2, null);
        $table = $table ?: strtolower($field . 's');
        $column = $column ?: $field;

        $qb = (new \Core\Database\QueryBuilder($this->connection))->from($table)->where($column, '=', $value);
        if ($qb->first() !== null) {
            $this->addError($field, "{$label} has already been taken.");
        }
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
