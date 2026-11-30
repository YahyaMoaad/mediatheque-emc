<?php

declare(strict_types=1);

/*
 * Real, well-known works used as demo catalogue.
 *
 * credits: [lastName, firstName|null, ContributionRole value] credited on the work.
 * translator: [lastName, firstName] credited on the French edition (only when the attribution is certain).
 * duration: minutes (DVD only).
 * ISBNs are NOT listed here: fixtures generate fictitious ones (see docs/DECISIONS.md).
 */
return [
    // --- Romans français ---
    ['title' => 'L\'Étranger', 'lang' => 'fr', 'year' => 1942, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Camus', 'Albert', 'AUTHOR']]],
    ['title' => 'La Peste', 'lang' => 'fr', 'year' => 1947, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Camus', 'Albert', 'AUTHOR']]],
    ['title' => 'Le Petit Prince', 'lang' => 'fr', 'year' => 1943, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Saint-Exupéry', 'Antoine de', 'AUTHOR']]],
    ['title' => 'Les Misérables', 'lang' => 'fr', 'year' => 1862, 'type' => 'BOOK', 'publisher' => 'Le Livre de Poche', 'credits' => [['Hugo', 'Victor', 'AUTHOR']]],
    ['title' => 'Notre-Dame de Paris', 'lang' => 'fr', 'year' => 1831, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Hugo', 'Victor', 'AUTHOR']]],
    ['title' => 'Madame Bovary', 'lang' => 'fr', 'year' => 1857, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Flaubert', 'Gustave', 'AUTHOR']]],
    ['title' => 'Germinal', 'lang' => 'fr', 'year' => 1885, 'type' => 'BOOK', 'publisher' => 'Le Livre de Poche', 'credits' => [['Zola', 'Émile', 'AUTHOR']]],
    ['title' => 'Le Comte de Monte-Cristo', 'lang' => 'fr', 'year' => 1844, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Dumas', 'Alexandre', 'AUTHOR']]],
    ['title' => 'Bel-Ami', 'lang' => 'fr', 'year' => 1885, 'type' => 'BOOK', 'publisher' => 'Le Livre de Poche', 'credits' => [['Maupassant', 'Guy de', 'AUTHOR']]],
    ['title' => 'Candide', 'lang' => 'fr', 'year' => 1759, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Voltaire', null, 'AUTHOR']]],
    ['title' => 'Le Rouge et le Noir', 'lang' => 'fr', 'year' => 1830, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Stendhal', null, 'AUTHOR']]],
    ['title' => 'Le Père Goriot', 'lang' => 'fr', 'year' => 1835, 'type' => 'BOOK', 'publisher' => 'Le Livre de Poche', 'credits' => [['Balzac', 'Honoré de', 'AUTHOR']]],
    ['title' => 'Vingt mille lieues sous les mers', 'lang' => 'fr', 'year' => 1870, 'type' => 'BOOK', 'publisher' => 'Le Livre de Poche', 'credits' => [['Verne', 'Jules', 'AUTHOR']]],
    ['title' => 'Les Fleurs du mal', 'lang' => 'fr', 'year' => 1857, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Baudelaire', 'Charles', 'AUTHOR']]],
    ['title' => 'Mémoires d\'Hadrien', 'lang' => 'fr', 'year' => 1951, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Yourcenar', 'Marguerite', 'AUTHOR']]],
    ['title' => 'L\'Élégance du hérisson', 'lang' => 'fr', 'year' => 2006, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Barbery', 'Muriel', 'AUTHOR']]],
    ['title' => 'Chanson douce', 'lang' => 'fr', 'year' => 2016, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Slimani', 'Leïla', 'AUTHOR']]],
    ['title' => 'Le Pays des autres', 'lang' => 'fr', 'year' => 2020, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Slimani', 'Leïla', 'AUTHOR']]],

    // --- Littérature marocaine ---
    ['title' => 'La Nuit sacrée', 'lang' => 'fr', 'year' => 1987, 'type' => 'BOOK', 'publisher' => 'Seuil', 'credits' => [['Ben Jelloun', 'Tahar', 'AUTHOR']]],
    ['title' => 'L\'Enfant de sable', 'lang' => 'fr', 'year' => 1985, 'type' => 'BOOK', 'publisher' => 'Seuil', 'credits' => [['Ben Jelloun', 'Tahar', 'AUTHOR']]],
    ['title' => 'Le Pain nu', 'original' => 'Al-Khubz al-hafi', 'lang' => 'ar', 'year' => 1973, 'type' => 'BOOK', 'publisher' => 'Seuil', 'credits' => [['Choukri', 'Mohamed', 'AUTHOR']], 'translator' => ['Ben Jelloun', 'Tahar']],
    ['title' => 'Le Passé simple', 'lang' => 'fr', 'year' => 1954, 'type' => 'BOOK', 'publisher' => 'Denoël', 'credits' => [['Chraïbi', 'Driss', 'AUTHOR']]],
    ['title' => 'La Civilisation, ma Mère !...', 'lang' => 'fr', 'year' => 1972, 'type' => 'BOOK', 'publisher' => 'Denoël', 'credits' => [['Chraïbi', 'Driss', 'AUTHOR']]],
    ['title' => 'Les Étoiles de Sidi Moumen', 'lang' => 'fr', 'year' => 2010, 'type' => 'BOOK', 'publisher' => 'Flammarion', 'credits' => [['Binebine', 'Mahi', 'AUTHOR']]],
    ['title' => 'Le Fou du roi', 'lang' => 'fr', 'year' => 2017, 'type' => 'BOOK', 'publisher' => 'Stock', 'credits' => [['Binebine', 'Mahi', 'AUTHOR']]],
    ['title' => 'L\'Étrange Affaire du pantalon de Dassoukine', 'lang' => 'fr', 'year' => 2012, 'type' => 'BOOK', 'publisher' => 'Julliard', 'credits' => [['Laroui', 'Fouad', 'AUTHOR']]],
    ['title' => 'Le Jour du roi', 'lang' => 'fr', 'year' => 2010, 'type' => 'BOOK', 'publisher' => 'Seuil', 'credits' => [['Taïa', 'Abdellah', 'AUTHOR']]],
    ['title' => 'Rêves de femmes', 'original' => 'Dreams of Trespass', 'lang' => 'en', 'year' => 1994, 'type' => 'BOOK', 'publisher' => 'Albin Michel', 'credits' => [['Mernissi', 'Fatima', 'AUTHOR']]],

    // --- Classiques étrangers ---
    ['title' => 'Cent ans de solitude', 'original' => 'Cien años de soledad', 'lang' => 'es', 'year' => 1967, 'type' => 'BOOK', 'publisher' => 'Seuil', 'credits' => [['García Márquez', 'Gabriel', 'AUTHOR']], 'translator' => ['Durand', 'Claude']],
    ['title' => '1984', 'original' => 'Nineteen Eighty-Four', 'lang' => 'en', 'year' => 1949, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Orwell', 'George', 'AUTHOR']], 'translator' => ['Audiberti', 'Amélie']],
    ['title' => 'Le Vieil Homme et la Mer', 'original' => 'The Old Man and the Sea', 'lang' => 'en', 'year' => 1952, 'type' => 'BOOK', 'publisher' => 'Gallimard', 'credits' => [['Hemingway', 'Ernest', 'AUTHOR']], 'translator' => ['Dutourd', 'Jean']],
    ['title' => 'Crime et Châtiment', 'original' => 'Prestuplenie i nakazanie', 'lang' => 'ru', 'year' => 1866, 'type' => 'BOOK', 'publisher' => 'Actes Sud', 'credits' => [['Dostoïevski', 'Fiodor', 'AUTHOR']], 'translator' => ['Markowicz', 'André']],
    ['title' => 'L\'Alchimiste', 'original' => 'O Alquimista', 'lang' => 'pt', 'year' => 1988, 'type' => 'BOOK', 'publisher' => 'J\'ai lu', 'credits' => [['Coelho', 'Paulo', 'AUTHOR']], 'translator' => ['Orecchioni', 'Jean']],
    ['title' => 'Le Seigneur des anneaux', 'original' => 'The Lord of the Rings', 'lang' => 'en', 'year' => 1954, 'type' => 'BOOK', 'publisher' => 'Christian Bourgois', 'credits' => [['Tolkien', 'J. R. R.', 'AUTHOR']], 'translator' => ['Ledoux', 'Francis']],
    ['title' => 'Harry Potter à l\'école des sorciers', 'original' => 'Harry Potter and the Philosopher\'s Stone', 'lang' => 'en', 'year' => 1997, 'type' => 'BOOK', 'publisher' => 'Gallimard Jeunesse', 'credits' => [['Rowling', 'J. K.', 'AUTHOR']], 'translator' => ['Ménard', 'Jean-François']],
    ['title' => 'Le Prophète', 'original' => 'The Prophet', 'lang' => 'en', 'year' => 1923, 'type' => 'BOOK', 'publisher' => 'Le Livre de Poche', 'credits' => [['Gibran', 'Khalil', 'AUTHOR']]],
    ['title' => 'Impasse des deux palais', 'original' => 'Bayn al-Qasrayn', 'lang' => 'ar', 'year' => 1956, 'type' => 'BOOK', 'publisher' => 'JC Lattès', 'credits' => [['Mahfouz', 'Naguib', 'AUTHOR']]],
    ['title' => 'Saison de la migration vers le nord', 'original' => 'Mawsim al-hijra ila al-shamal', 'lang' => 'ar', 'year' => 1966, 'type' => 'BOOK', 'publisher' => 'Actes Sud', 'credits' => [['Salih', 'Tayeb', 'AUTHOR']]],
    ['title' => 'Orgueil et Préjugés', 'original' => 'Pride and Prejudice', 'lang' => 'en', 'year' => 1813, 'type' => 'BOOK', 'publisher' => 'Le Livre de Poche', 'credits' => [['Austen', 'Jane', 'AUTHOR']]],
    ['title' => 'Don Quichotte', 'original' => 'Don Quijote de la Mancha', 'lang' => 'es', 'year' => 1605, 'type' => 'BOOK', 'publisher' => 'Seuil', 'credits' => [['Cervantes', 'Miguel de', 'AUTHOR']], 'translator' => ['Schulman', 'Aline']],
    ['title' => 'Le Meilleur des mondes', 'original' => 'Brave New World', 'lang' => 'en', 'year' => 1932, 'type' => 'BOOK', 'publisher' => 'Plon', 'credits' => [['Huxley', 'Aldous', 'AUTHOR']], 'translator' => ['Castier', 'Jules']],
    ['title' => 'L\'Ombre du vent', 'original' => 'La sombra del viento', 'lang' => 'es', 'year' => 2001, 'type' => 'BOOK', 'publisher' => 'Grasset', 'credits' => [['Ruiz Zafón', 'Carlos', 'AUTHOR']], 'translator' => ['Maspero', 'François']],

    // --- Bandes dessinées ---
    ['title' => 'Astérix le Gaulois', 'lang' => 'fr', 'year' => 1961, 'type' => 'COMIC', 'publisher' => 'Hachette', 'credits' => [['Goscinny', 'René', 'SCRIPTWRITER'], ['Uderzo', 'Albert', 'ARTIST']]],
    ['title' => 'Tintin au Tibet', 'lang' => 'fr', 'year' => 1960, 'type' => 'COMIC', 'publisher' => 'Casterman', 'credits' => [['Hergé', null, 'AUTHOR']]],
    ['title' => 'On a marché sur la Lune', 'lang' => 'fr', 'year' => 1954, 'type' => 'COMIC', 'publisher' => 'Casterman', 'credits' => [['Hergé', null, 'AUTHOR']]],
    ['title' => 'Persepolis', 'lang' => 'fr', 'year' => 2000, 'type' => 'COMIC', 'publisher' => 'L\'Association', 'credits' => [['Satrapi', 'Marjane', 'AUTHOR']]],
    ['title' => 'L\'Arabe du futur', 'lang' => 'fr', 'year' => 2014, 'type' => 'COMIC', 'publisher' => 'Allary Éditions', 'credits' => [['Sattouf', 'Riad', 'AUTHOR']]],
    ['title' => 'Maus', 'original' => 'Maus', 'lang' => 'en', 'year' => 1986, 'type' => 'COMIC', 'publisher' => 'Flammarion', 'credits' => [['Spiegelman', 'Art', 'AUTHOR']], 'translator' => ['Ertel', 'Judith']],
    ['title' => 'Blacksad : Quelque part entre les ombres', 'lang' => 'fr', 'year' => 2000, 'type' => 'COMIC', 'publisher' => 'Dargaud', 'credits' => [['Díaz Canales', 'Juan', 'SCRIPTWRITER'], ['Guarnido', 'Juanjo', 'ARTIST']]],
    ['title' => 'Les Dalton dans le blizzard', 'lang' => 'fr', 'year' => 1963, 'type' => 'COMIC', 'publisher' => 'Dupuis', 'credits' => [['Goscinny', 'René', 'SCRIPTWRITER'], ['Morris', null, 'ARTIST']]],
    ['title' => 'Le Chat du rabbin', 'lang' => 'fr', 'year' => 2002, 'type' => 'COMIC', 'publisher' => 'Dargaud', 'credits' => [['Sfar', 'Joann', 'AUTHOR']]],
    ['title' => 'One Piece – À l\'aube d\'une grande aventure', 'original' => 'One Piece', 'lang' => 'ja', 'year' => 1997, 'type' => 'COMIC', 'publisher' => 'Glénat', 'credits' => [['Oda', 'Eiichirō', 'AUTHOR']]],

    // --- Films ---
    ['title' => 'Le Fabuleux Destin d\'Amélie Poulain', 'lang' => 'fr', 'year' => 2001, 'type' => 'DVD', 'duration' => 122, 'credits' => [['Jeunet', 'Jean-Pierre', 'DIRECTOR'], ['Tautou', 'Audrey', 'ACTOR'], ['Tiersen', 'Yann', 'COMPOSER']]],
    ['title' => 'Intouchables', 'lang' => 'fr', 'year' => 2011, 'type' => 'DVD', 'duration' => 112, 'credits' => [['Nakache', 'Olivier', 'DIRECTOR'], ['Toledano', 'Éric', 'DIRECTOR'], ['Sy', 'Omar', 'ACTOR'], ['Cluzet', 'François', 'ACTOR']]],
    ['title' => 'Casablanca', 'original' => 'Casablanca', 'lang' => 'en', 'year' => 1942, 'type' => 'DVD', 'duration' => 102, 'credits' => [['Curtiz', 'Michael', 'DIRECTOR'], ['Bogart', 'Humphrey', 'ACTOR'], ['Bergman', 'Ingrid', 'ACTOR']]],
    ['title' => 'Ali Zaoua, prince de la rue', 'lang' => 'ar', 'year' => 2000, 'type' => 'DVD', 'duration' => 90, 'credits' => [['Ayouch', 'Nabil', 'DIRECTOR']]],
    ['title' => 'Les Chevaux de Dieu', 'lang' => 'ar', 'year' => 2012, 'type' => 'DVD', 'duration' => 115, 'credits' => [['Ayouch', 'Nabil', 'DIRECTOR']]],
    ['title' => 'Le Grand Voyage', 'lang' => 'fr', 'year' => 2004, 'type' => 'DVD', 'duration' => 108, 'credits' => [['Ferroukhi', 'Ismaël', 'DIRECTOR']]],
    ['title' => 'Le Voyage de Chihiro', 'original' => 'Sen to Chihiro no kamikakushi', 'lang' => 'ja', 'year' => 2001, 'type' => 'DVD', 'duration' => 125, 'credits' => [['Miyazaki', 'Hayao', 'DIRECTOR'], ['Hisaishi', 'Joe', 'COMPOSER']]],
    ['title' => 'La Haine', 'lang' => 'fr', 'year' => 1995, 'type' => 'DVD', 'duration' => 98, 'credits' => [['Kassovitz', 'Mathieu', 'DIRECTOR'], ['Cassel', 'Vincent', 'ACTOR']]],
    ['title' => 'Lawrence d\'Arabie', 'original' => 'Lawrence of Arabia', 'lang' => 'en', 'year' => 1962, 'type' => 'DVD', 'duration' => 222, 'credits' => [['Lean', 'David', 'DIRECTOR'], ['O\'Toole', 'Peter', 'ACTOR']]],
    ['title' => 'Le Parrain', 'original' => 'The Godfather', 'lang' => 'en', 'year' => 1972, 'type' => 'DVD', 'duration' => 175, 'credits' => [['Coppola', 'Francis Ford', 'DIRECTOR'], ['Brando', 'Marlon', 'ACTOR'], ['Pacino', 'Al', 'ACTOR'], ['Rota', 'Nino', 'COMPOSER']]],
    ['title' => 'Timbuktu', 'lang' => 'fr', 'year' => 2014, 'type' => 'DVD', 'duration' => 97, 'credits' => [['Sissako', 'Abderrahmane', 'DIRECTOR']]],
];
