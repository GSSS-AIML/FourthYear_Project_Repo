-- =============================================================================
-- Placement Agentic AI — Database Schema
-- Institution : GSSSIETW Mysuru, AIML Department
-- Team         : Batch 12 — Ananya V, Chandana K S, Divya K N, Srinidhi R
--
-- Structure only — NO data included.
-- To recreate: run Alembic migrations instead (preferred):
--     alembic upgrade head
-- Or import this file directly into MySQL:
--     mysql -u root email_agent < database_schema.sql
-- =============================================================================

CREATE DATABASE IF NOT EXISTS email_agent
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE email_agent;

-- -----------------------------------------------------------------------------
-- Table: student
-- Stores full student profiles imported from the college portal.
-- One row per student. Populated externally; read-only for this system.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student (
    id                   INT            NOT NULL AUTO_INCREMENT,
    usn                  VARCHAR(10)    NOT NULL,
    name                 VARCHAR(500)   NOT NULL,
    FirstName            TEXT,
    MiddleName           TEXT,
    LastName             TEXT,
    FullName             TEXT,
    CandidateId          TEXT,
    email                TEXT,
    mobile               TEXT,
    Degree               TEXT,
    dept                 TEXT,
    batch                TEXT,                        -- graduation year e.g. "2027"
    `10thp`              DECIMAL(5,2),                -- 10th percentage
    `12thp`              TEXT,                        -- 12th percentage (stored as text)
    dipper               DECIMAL(5,2),                -- diploma percentage
    backlogs             INT            DEFAULT 0,
    is_placed            SMALLINT       DEFAULT 0,    -- 1 = placed
    placed_company       TEXT,
    placed_ctc           VARCHAR(100),
    RESUME               TEXT,
    LinkedInlink         TEXT,
    CGPA                 DECIMAL(5,2),
    DOB                  TEXT,
    Gender               TEXT,
    BloodGroup           TEXT,
    Adhaar               TEXT,
    DL                   TEXT,
    Passport             TEXT,
    Nationality          TEXT,
    Domicile             TEXT,
    MotherTongue         TEXT,
    Religion             TEXT,
    Caste                TEXT,
    CountryofBirth       TEXT,
    StateofBirth         TEXT,
    FatherName           TEXT,
    FatherOccupation     TEXT,
    FatherMobile         TEXT,
    FatherEmailId        TEXT,
    FatherIncome         TEXT,
    MotherName           TEXT,
    MotherOccupation     TEXT,
    MotherMobile         TEXT,
    MotherEmailId        TEXT,
    MotherIncome         TEXT,
    ModeofAdmission      TEXT,
    AdmissionCategory    TEXT,
    AcademicYear         TEXT,
    JoiningAcademicYear  TEXT,
    City                 TEXT,
    State                TEXT,
    Country              TEXT,
    PermanentAddress     TEXT,
    College              TEXT,
    SGPA1                TEXT,
    SGPA2                TEXT,
    SGPA3                TEXT,
    SGPA4                TEXT,
    SGPA5                TEXT,
    SGPA6                TEXT,
    SGPA7                TEXT,
    SGPA8                TEXT,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- -----------------------------------------------------------------------------
-- Table: placement_opportunity
-- One row per placement email processed by the system.
-- Stores extracted drive details, eligibility rules, and pipeline status.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS placement_opportunity (
    id                          INT            NOT NULL AUTO_INCREMENT,
    email_message_id            VARCHAR(255)   NOT NULL UNIQUE,  -- RFC Message-ID, dedup key
    thread_id                   VARCHAR(255),
    company_name                VARCHAR(255)   NOT NULL,
    job_role                    VARCHAR(255),
    job_description             TEXT,
    salary_package              VARCHAR(255),
    location                    VARCHAR(255),
    job_type                    VARCHAR(100),
    application_link            TEXT,
    registration_deadline       DATETIME,
    mandatory_status            VARCHAR(20)    DEFAULT 'OPTIONAL',  -- MANDATORY | OPTIONAL
    classification_confidence   DECIMAL(5,4),
    classification_reason       TEXT,
    -- Eligibility criteria extracted from the email
    minimum_cgpa                DECIMAL(5,2),
    maximum_backlogs            INT,
    minimum_10th_percentage     DECIMAL(5,2),
    minimum_12th_percentage     DECIMAL(5,2),
    minimum_diploma_percentage  DECIMAL(5,2),
    required_batch              VARCHAR(50),
    required_degree             VARCHAR(255),
    eligible_branches           JSON,           -- e.g. ["CSE", "AIML", "ISE"]
    required_skills             JSON,
    required_student_fields     JSON,
    required_documents          JSON,
    company_excel_template      VARCHAR(500),   -- path to saved company template file
    test_details                TEXT,
    interview_details           TEXT,
    number_of_openings          INT,
    additional_information      TEXT,
    source_email_subject        TEXT,
    source_email_body           TEXT,
    status                      VARCHAR(30)    DEFAULT 'RECEIVED',
    created_at                  DATETIME       DEFAULT CURRENT_TIMESTAMP,
    updated_at                  DATETIME       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- -----------------------------------------------------------------------------
-- Table: eligibility_result
-- Per-student per-drive eligibility decision.
-- Recomputed each time the pipeline runs for an opportunity.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS eligibility_result (
    id               INT      NOT NULL AUTO_INCREMENT,
    opportunity_id   INT      NOT NULL,
    student_id       INT      NOT NULL,
    eligible         BOOLEAN  NOT NULL,
    reason           TEXT,                -- semicolon-separated list of pass/fail reasons
    checked_at       DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    FOREIGN KEY (opportunity_id) REFERENCES placement_opportunity(id),
    FOREIGN KEY (student_id)     REFERENCES student(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- -----------------------------------------------------------------------------
-- Table: workflow_run
-- Tracks each pipeline execution as a state machine.
-- States: RECEIVED → ANALYZED → ELIGIBILITY_PROCESSING → ELIGIBILITY_COMPLETED
--         → NOTIFICATIONS_SENT → COMPLETED  (or FAILED at any step)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS workflow_run (
    id               INT          NOT NULL AUTO_INCREMENT,
    opportunity_id   INT,
    workflow_type    VARCHAR(100),
    current_state    VARCHAR(40)  DEFAULT 'RECEIVED',
    status           VARCHAR(20)  DEFAULT 'RUNNING',   -- RUNNING | COMPLETED | FAILED
    current_agent    VARCHAR(100),
    started_at       DATETIME     DEFAULT CURRENT_TIMESTAMP,
    completed_at     DATETIME,
    error_message    TEXT,
    retry_count      INT          DEFAULT 0,
    workflow_data    JSON,         -- arbitrary pipeline metadata (counts, recipients, etc.)
    PRIMARY KEY (id),
    FOREIGN KEY (opportunity_id) REFERENCES placement_opportunity(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- -----------------------------------------------------------------------------
-- Table: student_interest
-- Records each eligible student's YES / NO / NO_RESPONSE for optional drives.
-- The response_token_hash is used to verify signed interest-link clicks.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_interest (
    id                    INT         NOT NULL AUTO_INCREMENT,
    opportunity_id        INT         NOT NULL,
    student_id            INT         NOT NULL,
    status                VARCHAR(20) DEFAULT 'NO_RESPONSE',  -- INTERESTED | NOT_INTERESTED | NO_RESPONSE
    response_token_hash   VARCHAR(255),
    responded_at          DATETIME,
    created_at            DATETIME    DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    FOREIGN KEY (opportunity_id) REFERENCES placement_opportunity(id),
    FOREIGN KEY (student_id)     REFERENCES student(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- -----------------------------------------------------------------------------
-- Table: registration
-- Created when a student clicks YES on an optional drive interest link.
-- Represents a formal registration intent for the drive.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS registration (
    id                    INT         NOT NULL AUTO_INCREMENT,
    opportunity_id        INT         NOT NULL,
    student_id            INT         NOT NULL,
    interest_status       VARCHAR(20) DEFAULT 'INTERESTED',
    registration_data     JSON,
    registration_timestamp DATETIME,
    submission_status     VARCHAR(20) DEFAULT 'NOT_SUBMITTED',
    submitted_at          DATETIME,
    created_at            DATETIME    DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    FOREIGN KEY (opportunity_id) REFERENCES placement_opportunity(id),
    FOREIGN KEY (student_id)     REFERENCES student(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- -----------------------------------------------------------------------------
-- Table: student_placement
-- Records confirmed placements — which student was placed through which drive.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_placement (
    id               INT         NOT NULL AUTO_INCREMENT,
    opportunity_id   INT         NOT NULL,
    student_id       INT         NOT NULL,
    usn              VARCHAR(20) DEFAULT '',
    ctc              VARCHAR(100),
    placed_at        DATETIME    DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    FOREIGN KEY (opportunity_id) REFERENCES placement_opportunity(id),
    FOREIGN KEY (student_id)     REFERENCES student(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- -----------------------------------------------------------------------------
-- Table: deadline_alert
-- Deduplication table for deadline alert emails.
-- Prevents the same alert from firing more than once per opportunity per threshold.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS deadline_alert (
    id               INT      NOT NULL AUTO_INCREMENT,
    opportunity_id   INT      NOT NULL,
    alert_minutes    INT      NOT NULL,  -- minutes before deadline (e.g. 1440, 60, 30)
    sent_at          DATETIME,
    sent             BOOLEAN  DEFAULT FALSE,
    recipient        VARCHAR(255),
    PRIMARY KEY (id),
    FOREIGN KEY (opportunity_id) REFERENCES placement_opportunity(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
