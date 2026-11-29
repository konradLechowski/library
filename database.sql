CREATE DATABASE IF NOT EXISTS biblioteka
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE biblioteka;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user', 'librarian') NOT NULL DEFAULT 'user',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE authors (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE genres (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE books (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    isbn VARCHAR(20) NULL UNIQUE,
    genre_id INT UNSIGNED NULL,
    description TEXT NULL,
    published_year SMALLINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_books_genre
        FOREIGN KEY (genre_id) REFERENCES genres(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- Jedna książka może mieć wielu autorów.
CREATE TABLE book_authors (
    book_id INT UNSIGNED NOT NULL,
    author_id INT UNSIGNED NOT NULL,

    PRIMARY KEY (book_id, author_id),

    CONSTRAINT fk_book_authors_book
        FOREIGN KEY (book_id) REFERENCES books(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_book_authors_author
        FOREIGN KEY (author_id) REFERENCES authors(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- Każdy rekord oznacza jeden fizyczny egzemplarz książki.
CREATE TABLE copies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_id INT UNSIGNED NOT NULL,
    inventory_number VARCHAR(50) NOT NULL UNIQUE,
    status ENUM('available', 'reserved', 'loaned', 'lost', 'damaged')
        NOT NULL DEFAULT 'available',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_copies_book
        FOREIGN KEY (book_id) REFERENCES books(id)
        ON DELETE CASCADE,

    INDEX idx_copies_book_status (book_id, status)
) ENGINE=InnoDB;

CREATE TABLE reservations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    copy_id INT UNSIGNED NULL,

    -- Termin, do którego użytkownik ma odebrać książkę.
    pickup_deadline DATE NOT NULL,

    status ENUM('pending', 'approved', 'cancelled', 'expired', 'fulfilled')
        NOT NULL DEFAULT 'pending',

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    approved_at DATETIME NULL,
    approved_by INT UNSIGNED NULL,
    cancelled_at DATETIME NULL,

    CONSTRAINT fk_reservations_user
        FOREIGN KEY (user_id) REFERENCES users(id),

    CONSTRAINT fk_reservations_book
        FOREIGN KEY (book_id) REFERENCES books(id),

    CONSTRAINT fk_reservations_copy
        FOREIGN KEY (copy_id) REFERENCES copies(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_reservations_librarian
        FOREIGN KEY (approved_by) REFERENCES users(id)
        ON DELETE SET NULL,

    INDEX idx_reservations_status_deadline (status, pickup_deadline),
    INDEX idx_reservations_user_status (user_id, status)
) ENGINE=InnoDB;

CREATE TABLE loans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT UNSIGNED NULL UNIQUE,
    copy_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,

    loaned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    due_at DATE NOT NULL,
    returned_at DATETIME NULL,

    issued_by INT UNSIGNED NOT NULL,
    received_by INT UNSIGNED NULL,

    CONSTRAINT fk_loans_reservation
        FOREIGN KEY (reservation_id) REFERENCES reservations(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_loans_copy
        FOREIGN KEY (copy_id) REFERENCES copies(id),

    CONSTRAINT fk_loans_user
        FOREIGN KEY (user_id) REFERENCES users(id),

    CONSTRAINT fk_loans_issued_by
        FOREIGN KEY (issued_by) REFERENCES users(id),

    CONSTRAINT fk_loans_received_by
        FOREIGN KEY (received_by) REFERENCES users(id)
        ON DELETE SET NULL,

    INDEX idx_loans_user_returned (user_id, returned_at),
    INDEX idx_loans_due_returned (due_at, returned_at),
    INDEX idx_loans_copy_returned (copy_id, returned_at)
) ENGINE=InnoDB;