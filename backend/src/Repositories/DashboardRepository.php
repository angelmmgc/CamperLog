<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

/**
 * Consultas agregadas del panel de inicio (KPIs y alertas).
 *
 * Contrato: docs/api-contract.md §4 — recurso `dashboard`
 * (GET /dashboard y GET /dashboard/alerts).
 * Este repositorio solo devuelve datos crudos con nombres estables; el
 * Service los reescupa al formato que consuma el frontend.
 *
 * Umbrales de alerta (documentados aquí porque no están en la BD):
 *  - documentos: vence <= hoy + 30 días (incluye ya vencidos)
 *  - mantenimientos: estado 'Pendiente' con fecha <= hoy (vencidos)
 *  - averías: todas las 'Abierta'
 */
final class DashboardRepository extends Repository
{
    /**
     * KPIs agregados del panel (la maqueta asume un vehículo por usuario,
     * así que los totales son globales; el filtro por vehículo se añadirá
     * cuando el frontend lo pida).
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $row = $this->one(
            "SELECT
                (SELECT count(*) FROM viajes) AS viajes,
                (SELECT count(*) FROM viajes WHERE NOT finalizado) AS viajes_activos,
                (SELECT COALESCE(sum(km), 0) FROM viajes)::float8 AS km_totales,
                (SELECT COALESCE(sum(importe), 0) FROM gastos)::float8 AS gastos_totales,
                (SELECT COALESCE(sum(importe), 0) FROM gastos
                  WHERE fecha >= date_trunc('month', CURRENT_DATE)::date)::float8 AS gastos_mes,
                (SELECT count(*) FROM mantenimientos WHERE estado = 'Pendiente') AS mantenimientos_pendientes,
                (SELECT count(*) FROM averias WHERE estado = 'Abierta') AS averias_abiertas,
                (SELECT count(*) FROM documentos
                  WHERE vence IS NOT NULL AND vence <= CURRENT_DATE + 30) AS documentos_por_vencer"
        );

        return $row ?? [];
    }

    /**
     * Alertas activas del panel, unificadas con un formato común:
     * origen ('documento' | 'mantenimiento' | 'averia'), id, titulo, fecha
     * ('YYYY-MM-DD') y motivo.
     *
     * @return list<array<string, mixed>>
     */
    public function alerts(): array
    {
        return $this->all(
            "SELECT 'documento' AS origen,
                    d.id,
                    d.nombre AS titulo,
                    to_char(d.vence, 'YYYY-MM-DD') AS fecha,
                    CASE WHEN d.vence < CURRENT_DATE THEN 'vencido' ELSE 'por_vencer' END AS motivo
               FROM documentos d
              WHERE d.vence IS NOT NULL AND d.vence <= CURRENT_DATE + 30
            UNION ALL
             SELECT 'mantenimiento',
                    m.id,
                    m.tipo,
                    to_char(m.fecha, 'YYYY-MM-DD'),
                    'pendiente_vencido'
               FROM mantenimientos m
              WHERE m.estado = 'Pendiente' AND m.fecha <= CURRENT_DATE
            UNION ALL
             SELECT 'averia',
                    a.id,
                    left(a.descripcion, 60),
                    to_char(a.fecha, 'YYYY-MM-DD'),
                    'abierta'
               FROM averias a
              WHERE a.estado = 'Abierta'
            ORDER BY fecha, origen"
        );
    }
}
