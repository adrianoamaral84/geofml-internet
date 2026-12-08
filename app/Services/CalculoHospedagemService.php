<?php

namespace App\Services;

use App\Hospede;
use App\Horario;
use Carbon\Carbon;
use RuntimeException;

class CalculoHospedagemService
{
    public function calcular(Hospede $hospedagem)
    {
        $timezone = 'America/Sao_Paulo';

        $horarios = Horario::first();

        if (!$horarios) {
            throw new RuntimeException(
                'Os horários de entrada, saída e tolerância não estão configurados.'
            );
        }

        /*
         * A tarifa armazenada no pedido já contém o desconto aplicável
         * (inclusive Mecenas). Não aplicar desconto novamente aqui.
         */
        $valorTarifa = (float) $hospedagem->valorTarifaComDesconto();
        $tolerancia = (int) $horarios->tolerancia;

        $dataInicio = Carbon::parse(
            $hospedagem->data_inicio,
            $timezone
        )->startOfDay();

        $dataTermino = Carbon::parse(
            $hospedagem->data_termino,
            $timezone
        )->startOfDay();

        /*
         * No checkout antecipado, a data efetiva de saída substitui
         * a data final originalmente contratada para o cálculo.
         *
         * Exemplo: reserva de 20 a 25, checkout no dia 24:
         * 4 diárias (20, 21, 22 e 23).
         *
         * Sem checkout registrado, continua valendo o período contratado.
         */
        $checkoutAt = $hospedagem->checkout_at
            ? Carbon::parse($hospedagem->checkout_at, $timezone)
            : null;

        $dataTerminoCalculo = $dataTermino->copy();

        if (
            $checkoutAt &&
            $checkoutAt->copy()->startOfDay()->lt($dataTermino)
        ) {
            $dataTerminoCalculo = $checkoutAt->copy()->startOfDay();
        }

        $diariasContratadas = $dataInicio->diffInDays($dataTerminoCalculo);

        if ($diariasContratadas < 1) {
            $diariasContratadas = 1;
        }

        $extraEntrada = 0;
        $extraSaida = 0;

        $checkinAntecipado = false;
        $checkoutAtrasado = false;

        /*
         * ENTRADA ANTECIPADA
         * Mantém integralmente a regra existente.
         */
        if ($hospedagem->checkin_at) {
            $checkinAt = Carbon::parse(
                $hospedagem->checkin_at,
                $timezone
            );

            $limiteEntrada = $dataInicio
                ->copy()
                ->setTimeFromTimeString($horarios->entrada)
                ->subHours($tolerancia);

            if ($checkinAt->copy()->startOfDay()->lt($dataInicio)) {
                $extraEntrada = $checkinAt
                    ->copy()
                    ->startOfDay()
                    ->diffInDays($dataInicio);

                $checkinAntecipado = true;
            } elseif (
                $checkinAt->isSameDay($dataInicio) &&
                $checkinAt->lt($limiteEntrada)
            ) {
                $extraEntrada = 1;
                $checkinAntecipado = true;
            }
        }

        /*
         * SAÍDA APÓS O HORÁRIO / DATA
         *
         * Quando o checkout já foi registrado, usa seu horário real.
         * Antes do checkout, mantém a apuração dinâmica pelo horário atual.
         *
         * A tolerância é aplicada sobre a data final efetiva do cálculo:
         * a contratada ou a antecipada registrada no checkout.
         */
        $momentoFinal = $checkoutAt ?: Carbon::now($timezone);

        $limiteCheckout = $dataTerminoCalculo
            ->copy()
            ->setTimeFromTimeString($horarios->saida)
            ->addHours($tolerancia);

        if ($momentoFinal->gt($limiteCheckout)) {
            $checkoutAtrasado = true;

            $extraSaida = $dataTerminoCalculo->diffInDays(
                $momentoFinal->copy()->startOfDay()
            );

            $limiteCheckoutDoDia = $momentoFinal
                ->copy()
                ->startOfDay()
                ->setTimeFromTimeString($horarios->saida)
                ->addHours($tolerancia);

            if ($momentoFinal->gt($limiteCheckoutDoDia)) {
                $extraSaida++;
            }
        }

        $dias = $diariasContratadas + $extraEntrada + $extraSaida;

        $valorTotal = round($valorTarifa * $dias, 2);
        $valorPago = round((float) ($hospedagem->valor_pago ?? 0), 2);
        $valorRestante = max(0, round($valorTotal - $valorPago, 2));

        return [
            'dias' => $dias,
            'diarias_contratadas' => $diariasContratadas,
            'diarias_extra_entrada' => $extraEntrada,
            'diarias_extra_saida' => $extraSaida,
            'valor_tarifa' => $valorTarifa,
            'valor_total' => $valorTotal,
            'valor_pago' => $valorPago,
            'valor_restante' => $valorRestante,
            'checkin_antecipado' => $checkinAntecipado,
            'checkout_atrasado' => $checkoutAtrasado,
        ];
    }
}
