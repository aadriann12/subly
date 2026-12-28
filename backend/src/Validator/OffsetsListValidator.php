<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class OffsetsListValidator extends ConstraintValidator
{
    private const REGEX = '/^\d{1,3}(,\s*\d{1,3}){0,15}$/';

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof OffsetsList) {
            throw new UnexpectedTypeException($constraint, OffsetsList::class);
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
        if (preg_match(self::REGEX, $value) !== 1) {
            $this->context->buildViolation($constraint->message)->addViolation();

            return;
        }
        if ($constraint->budgetThresholds) {
            foreach (explode(',', $value) as $part) {
                $n = (int) trim($part);
                if ($n <= 0 || $n > 100) {
                    $this->context->buildViolation('Cada umbral de presupuesto debe estar entre 1 y 100.')->addViolation();

                    return;
                }
            }
        }
    }
}
