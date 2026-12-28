<?php

declare(strict_types=1);

namespace App\Validator;

use App\ApiResource\SubscriptionResource;
use App\Domain\Finance\MoneyMath;
use Brick\Math\BigDecimal;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class ValidSubscriptionValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidSubscription) {
            throw new UnexpectedTypeException($constraint, ValidSubscription::class);
        }
        if (!$value instanceof SubscriptionResource) {
            return;
        }

        if ($value->next !== '' && $value->start !== '' && $value->next < $value->start) {
            $this->context->buildViolation('La fecha del próximo cobro no puede ser anterior al inicio.')
                ->atPath('next')
                ->addViolation();
        }
        if ($value->end !== '' && $value->start !== '' && $value->end < $value->start) {
            $this->context->buildViolation('La fecha de fin no puede ser anterior al inicio.')
                ->atPath('end')
                ->addViolation();
        }
        if (MoneyMath::isValidMoney($value->price)) {
            $price = BigDecimal::of($value->price);
            if ($value->discount !== '' && MoneyMath::isValidMoney($value->discount) && BigDecimal::of($value->discount)->isGreaterThan($price)) {
                $this->context->buildViolation('El descuento no puede superar el precio.')
                    ->atPath('discount')
                    ->addViolation();
            }
            if ($value->individual !== '' && MoneyMath::isValidMoney($value->individual) && BigDecimal::of($value->individual)->isGreaterThan($price)) {
                $this->context->buildViolation('El coste individual no puede superar el precio total.')
                    ->atPath('individual')
                    ->addViolation();
            }
        }
        if ($value->state === 'trial' && $value->trial === '') {
            $this->context->buildViolation('Indica la fecha de fin de prueba para el estado trial.')
                ->atPath('trial')
                ->addViolation();
        }
        if ($value->state === 'ending' && $value->end === '') {
            $this->context->buildViolation('Indica la fecha de fin para una suscripción en estado ending.')
                ->atPath('end')
                ->addViolation();
        }
        if ($value->period === 'prepaid' && $value->end === '') {
            $this->context->buildViolation('Indica la fecha de fin de cobertura para una suscripción prepagada.')
                ->atPath('end')
                ->addViolation();
        }
    }
}
