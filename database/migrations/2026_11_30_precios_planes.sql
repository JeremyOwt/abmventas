-- Precios y límites de lanzamiento (precios finales en pesos: la plataforma factura como
-- monotributista, sin IVA discriminado). Básico gratis con 100 ventas por mes.
UPDATE planes SET precio_mensual = 0.00, limite_ventas_mes = 100 WHERE nombre = 'Basico';
UPDATE planes SET precio_mensual = 25000.00 WHERE nombre = 'Profesional';
UPDATE planes SET precio_mensual = 60000.00 WHERE nombre = 'Premium';
