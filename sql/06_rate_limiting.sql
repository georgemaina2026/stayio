-- ============================================================================
-- STAYIO — authentication rate limiting
--
-- Run after 05_ledger.sql. Re-runnable: it only creates a table it owns.
--
-- Added because neither /api/auth/login nor /api/auth/pin limited attempts, and
-- the PIN endpoint is the one that mattered. A PIN is six digits — a million
-- values — and it issues exactly the same token pair as a password login, so
-- unlimited guesses against it is a full authentication bypass given an
-- afternoon. Passwords are twenty random characters and not realistically
-- guessable, but the same endpoint also leaks whether an account exists if you
-- can measure enough attempts, and a password nobody rotated may be weak.
--
-- One row per FAILED attempt, so a correct sign-in never counts against anyone
-- and a busy front desk cannot lock itself out by working normally. Rows are
-- counted within a sliding window and deleted for that key on success.
--
-- Deliberately a table rather than APCu, Redis or a file:
--
--   * APCu is per-process. Under PHP-FPM each worker keeps its own copy, so a
--     limit of ten becomes ten per worker — and on cPanel the worker count is
--     neither known nor stable.
--   * Redis is not available on shared hosting.
--   * Files need locking to count correctly under concurrency, which is the
--     one condition that matters here, since an attacker sends requests in
--     parallel precisely to beat the counter.
--
-- The database is already a hard dependency of every authenticated request and
-- it is shared across workers, which is the property the counter needs.
-- ============================================================================

CREATE TABLE IF NOT EXISTS auth_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    -- Which limit this belongs to: 'login', 'login_ip', 'pin', 'refresh'.
    scope        VARCHAR(32)  NOT NULL,

    -- What is being limited. An address, or an address and username together.
    -- 190 characters so the index fits within the 767-byte prefix limit on
    -- utf8mb4 installs that still use the old InnoDB row format.
    identifier   VARCHAR(190) NOT NULL,

    attempted_at DATETIME     NOT NULL,

    PRIMARY KEY (id),

    -- The only read is "how many rows for this scope and identifier since T",
    -- and the only bulk delete is by age. Both are served here; attempted_at
    -- trails the equality columns so the range scan happens last.
    INDEX idx_lookup (scope, identifier, attempted_at),
    INDEX idx_pruning (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
