-- Разовый бэкфилл logo_path для существующих мероприятий с дефолтными логотипами.
-- Идемпотентно: заполняет только пустые значения.
UPDATE events
SET logo_path = 'assets/event-newyear.jpg'
WHERE event_type = 'новогоднее' AND (logo_path IS NULL OR logo_path = '');

UPDATE events
SET logo_path = 'assets/event-kupala.jpg'
WHERE event_type = 'купала' AND (logo_path IS NULL OR logo_path = '');
