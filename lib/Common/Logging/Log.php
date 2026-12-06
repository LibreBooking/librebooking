<?php

if (file_exists(ROOT_DIR . 'vendor/autoload.php')) {
    require_once ROOT_DIR . 'vendor/autoload.php';
}

use Monolog\Formatter\LineFormatter;
use Monolog\Logger;
use Monolog\Level;
use Monolog\Handler\StreamHandler;
use Monolog\LogRecord;
use Monolog\Processor\WebProcessor;

class Log
{
    /**
     * @var Log
     */
    private static $_instance;

    /**
     * @var Logger
     */
    private $logger;

    /**
     * @var Logger
     */
    private $sqlLogger;

    private function __construct()
    {
        $this->logger = new Logger('app');
        $this->sqlLogger = new Logger('sql');

        $log_level = self::getLogLevel();

        $log_folder = null;
        $log_sql = false;

        if ($log_level != 'none') {
            $log_folder = rtrim(Configuration::Instance()->GetKey(ConfigKeys::LOGGING_FOLDER), '/');
            $log_sql = Configuration::Instance()->GetKey(ConfigKeys::LOGGING_SQL, new BooleanConverter());
            switch ($log_level) {
                case 'debug':
                    $this->logger->pushHandler(self::appHandler(path: $log_folder . '/app.log', level: Level::Debug));
                    break;
                case 'error':
                    $this->logger->pushHandler(self::appHandler(path: $log_folder . '/app.log', level: Level::Error));
                    break;
            }
            // processors run last-pushed first, so this one sees what WebProcessor adds
            $this->logger->pushProcessor(static function (LogRecord $record): LogRecord {
                // a query string can carry credentials such as icskey or an activation code
                foreach (['url', 'referrer'] as $field) {
                    if (is_string($record->extra[$field] ?? null)) {
                        $record->extra[$field] = explode(separator: '?', string: $record->extra[$field], limit: 2)[0];
                    }
                }
                return $record;
            });
            $this->logger->pushProcessor(new WebProcessor());
        }
        if ($log_sql) {
            $this->sqlLogger->pushHandler(new StreamHandler($log_folder.'/sql.log', Level::Error));
        }
    }

    /**
     * A handler that writes the stack trace of a logged exception, with every record on one line.
     */
    private static function appHandler(string $path, Level $level): StreamHandler
    {
        $formatter = new LineFormatter();
        $formatter->includeStacktraces();
        // includeStacktraces() also allows line breaks, which would let a message forge log lines
        $formatter->allowInlineLineBreaks(allow: false);

        $handler = new StreamHandler(stream: $path, level: $level);
        $handler->setFormatter($formatter);

        return $handler;
    }

    /**
     * Takes the exception out of the arguments of a log call, so it can be passed to the logger
     * as context['exception'] (the PSR-3 convention). In the message an exception becomes its
     * class and message; the formatter adds the file, line, stack trace and previous exceptions.
     *
     * @param array<mixed> $args the arguments after the format string
     * @return array{array<mixed>, array{exception?: Throwable}} the values for the format string, and the context
     */
    private static function extractException(array $args): array
    {
        $context = [];
        foreach ($args as $i => $arg) {
            if ($arg instanceof Throwable) {
                $context['exception'] ??= $arg;
                $args[$i] = get_class($arg) . ': ' . $arg->getMessage();
            }
        }

        return [$args, $context];
    }

    /**
     * Gets the configured log level in lowercase, with a fallback to 'error' if not set.
     * @return string The log level ('none', 'error', or 'debug')
     */
    private static function getLogLevel(): string
    {
        return strtolower(Configuration::Instance()->GetKey(ConfigKeys::LOGGING_LEVEL) ?? 'error');
    }

    /**
     * @return Log
     */
    private static function &GetInstance()
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new Log();
        }

        return self::$_instance;
    }

    /**
     * @param string $message
     * @param mixed $args values for the placeholders in $message. A Throwable among them is
     *     logged with its stack trace, whether or not $message has a placeholder for it.
     */
    public static function Debug($message, $args = [])
    {
        if (self::getLogLevel() == 'none') {
            return;
        }

        try {
            $debugInfo = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)[0];

            $args = func_get_args();
            $format = array_shift($args);
            [$values, $context] = self::extractException(args: $args);
            $log = vsprintf(format: $format, values: $values);
            $log .= sprintf(' [File=%s,Line=%s]', $debugInfo['file'], $debugInfo['line']);

            $log = '[User=' . ServiceLocator::GetServer()->GetUserSession() . '] ' . $log;

            self::GetInstance()->logger->debug(message: $log, context: $context);
        } catch (Exception $ex) {
            echo $ex;
        }
    }

    /**
     * @param string $message
     * @param mixed $args values for the placeholders in $message. A Throwable among them is
     *     logged with its stack trace, whether or not $message has a placeholder for it.
     */
    public static function Error($message, $args = [])
    {
        if (self::getLogLevel() == 'none') {
            return;
        }

        try {
            $debugInfo = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)[0];

            $args = func_get_args();
            $format = array_shift($args);
            [$values, $context] = self::extractException(args: $args);
            $log = vsprintf(format: $format, values: $values);
            $log .= sprintf(' [File=%s,Line=%s]', $debugInfo['file'], $debugInfo['line']);

            $log = '[User=' . ServiceLocator::GetServer()->GetUserSession() . '] ' . $log;

            self::GetInstance()->logger->error(message: $log, context: $context);
        } catch (Exception $ex) {
        }
    }

    /**
     * @static
     * @param string $message
     * @param mixed $args
     * @return void
     */
    public static function Sql($message, $args = [])
    {
        try {
            if (!Configuration::Instance()->GetKey(ConfigKeys::LOGGING_SQL, new BooleanConverter())) {
                return;
            }
            $args = func_get_args();
            $log = vsprintf(format: array_shift($args), values: $args);
            $log = '[User=' . ServiceLocator::GetServer()->GetUserSession() . '] ' . $log;
            self::GetInstance()->sqlLogger->error($log);
        } catch (Exception $ex) {
        }
    }
    public static function DebugEnabled()
    {
        return self::getLogLevel() != 'none';
    }
}
