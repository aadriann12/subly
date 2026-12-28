<?php

declare(strict_types=1);

namespace App\Validator;

use App\Domain\Validation\SensitiveTextGuard;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class NoSensitiveNumbersValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof NoSensitiveNumbers) {
            throw new UnexpectedTypeException($constraint, NoSensitiveNumbers::class);
        }
        if ($value === null || $value === '') {
            return;
        }
        if (!\is_string($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();

            return;
        }
        if (SensitiveTextGuard::containsNullByte($value) || SensitiveTextGuard::containsCardLikeSequence($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
