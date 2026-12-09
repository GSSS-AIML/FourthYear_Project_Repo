-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 20, 2023 at 02:08 PM
-- Server version: 10.4.27-MariaDB
-- PHP Version: 8.0.25

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `flaskbtdb`
--

-- --------------------------------------------------------

--
-- Table structure for table `userdata`
--

CREATE TABLE `userdata` (
  `Named` varchar(50) DEFAULT NULL,
  `Email` varchar(50) DEFAULT NULL,
  `Pswd` varchar(50) DEFAULT NULL,
  `Phone` varchar(50) DEFAULT NULL,
  `Addr` varchar(4000) DEFAULT NULL,
  `Dob` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `userdata`
--

INSERT INTO `userdata` (`Named`, `Email`, `Pswd`, `Phone`, `Addr`, `Dob`) VALUES
('Sunil', 'madhsunil@gmail.com', '123456', '9036453696', 'Mysore', '06/02/2021'),
('Manvitha B', 'abc12@gmail.com', '1256', '9876543210', 'sdfg', '8/02/2001'),
('abcd', 'abcd@gmail.com', '1289', '9988024561', 'dfghjk', '19/01/1990'),
('MANVITHA ', 'abc1234@gmail.com', '1234', '9875642310', 'SDFGHJ', '28/02/1997'),
('ABCD', 'abc01@gmail.com', '1249', '545', '', '12/01/1995'),
('ABCD', 'abc01@gmail', '1249', '9875642310', '', '12/01/1995'),
('ABCD', 'abc01@gmail', '12456', '9875642310', '', '12/01/1995'),
('abc', 'abc12@gmail.com', '1234', '987654321', '23456', '12/01/1995'),
('abc', 'abc12@gmail.com', '1234', '9876543210', '23456', '12/01/1995'),
('john', 'john@gmail.com', 'john01', '1234567890', '', '08/05/2001');
COMMIT;

--
-- Table structure for table `history`
--

CREATE TABLE `history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `Email` varchar(50) DEFAULT NULL,
  `Filename` varchar(255) DEFAULT NULL,
  `Result` varchar(50) DEFAULT NULL,
  `Accuracy` varchar(20) DEFAULT NULL,
  `CreatedAt` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

--
-- Table structure for table `spam_history`
--

CREATE TABLE `spam_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `Email` varchar(50) DEFAULT NULL,
  `TextSnippet` varchar(500) DEFAULT NULL,
  `Result` varchar(20) DEFAULT NULL,
  `Accuracy` varchar(20) DEFAULT NULL,
  `CreatedAt` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
