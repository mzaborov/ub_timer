-- Логотип мероприятия для печатных документов.
-- Путь относительно каталога portal/ (например, uploads/events/38.jpg
-- или assets/event-newyear.jpg — дефолт для новогодних мероприятий).
ALTER TABLE events
  ADD COLUMN logo_path VARCHAR(512) NULL AFTER referee_person_id;
