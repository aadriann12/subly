<?php

declare(strict_types=1);

namespace App\Validator;

use App\Domain\Finance\MoneyMath;
use Brick\Math\BigDecimal;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class MoneyStringValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof MoneyString) {
            throw new UnexpectedTypeException($constraint, MoneyString::class);
        }
        if ($value === null) {
            return;
        }
        if (!\is_string($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();

            return;
        }
        if ($value === '' && $constraint->allowEmpty) {
            return;
        }
        if (!MoneyMath::isValidMoney($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();

            return;
        }
        if ($constraint->maxValue !== null && BigDecimal::of($value)->isGreaterThan(BigDecimal::of($constraint->maxValue))) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
