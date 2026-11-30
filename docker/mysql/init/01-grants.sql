-- Executed once, on first start of the MySQL container (empty volume).
-- Lets the application user create and manage the app databases
-- (app for dev, app_test for PHPUnit) without using root.
GRANT ALL PRIVILEGES ON `app%`.* TO 'app'@'%';
FLUSH PRIVILEGES;
