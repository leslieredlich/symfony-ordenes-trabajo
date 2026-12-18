<?php

namespace App\Enum;

/**
 * Estados de una orden de trabajo.
 *
 * Es una "backed enum" de PHP 8.1: Doctrine la guarda en la BD como su valor
 * (el string) y la devuelve como objeto enum. En Laravel sería un cast a enum.
 */
enum WorkOrderStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::InProgress => 'En proceso',
            self::Done => 'Terminada',
        };
    }

    /** Clase de Bootstrap para el badge del estado. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'text-bg-secondary',
            self::InProgress => 'text-bg-warning',
            self::Done => 'text-bg-success',
        };
    }
}
