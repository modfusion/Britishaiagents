<?php
declare(strict_types=1);

namespace App\Core;

final class Validator
{
    private array $errors = [];

    public function __construct(private array $data)
    {
    }

    public function required(string $field, string $message): self
    {
        if (trim((string) ($this->data[$field] ?? '')) === '') {
            $this->errors[$field] ??= $message;
        }
        return $this;
    }

    public function email(string $field, string $message): self
    {
        $v = trim((string) ($this->data[$field] ?? ''));
        if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] ??= $message;
        }
        return $this;
    }

    public function max(string $field, int $max, string $message): self
    {
        if (mb_strlen((string) ($this->data[$field] ?? '')) > $max) {
            $this->errors[$field] ??= $message;
        }
        return $this;
    }

    public function in(string $field, array $allowed, string $message): self
    {
        $v = (string) ($this->data[$field] ?? '');
        if ($v !== '' && !in_array($v, $allowed, true)) {
            $this->errors[$field] ??= $message;
        }
        return $this;
    }

    public function date(string $field, string $message): self
    {
        $v = (string) ($this->data[$field] ?? '');
        if ($v !== '') {
            $d = \DateTime::createFromFormat('Y-m-d', $v);
            if (!$d || $d->format('Y-m-d') !== $v) {
                $this->errors[$field] ??= $message;
            }
        }
        return $this;
    }

    public function check(bool $condition, string $field, string $message): self
    {
        if (!$condition) {
            $this->errors[$field] ??= $message;
        }
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }
}
