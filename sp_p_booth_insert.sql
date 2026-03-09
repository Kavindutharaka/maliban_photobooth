-- Run once on phvtechc_test
-- created_at is passed from the app as Sri Lanka time (UTC+5:30)

USE phvtechc_test;
GO

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME='p_booth' AND COLUMN_NAME='img_path')
    ALTER TABLE dbo.p_booth ADD img_path VARCHAR(255) NULL;
GO
IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME='p_booth' AND COLUMN_NAME='created_at')
    ALTER TABLE dbo.p_booth ADD created_at DATETIME DEFAULT GETDATE() NOT NULL;
GO

CREATE OR ALTER PROCEDURE dbo.sp_p_booth_insert
    @name       NVARCHAR(150),
    @tp         VARCHAR(15),
    @img_path   VARCHAR(255) = NULL,
    @created_at DATETIME     = NULL        -- passed as SL time from app; fallback to server time
AS
BEGIN
    SET NOCOUNT ON;

    INSERT INTO dbo.p_booth (name, tp, img_path, created_at)
    VALUES (
        @name,
        @tp,
        @img_path,
        ISNULL(@created_at, GETDATE())     -- use app-supplied SL time; fall back if NULL
    );

    SELECT SCOPE_IDENTITY() AS id;
END
GO
