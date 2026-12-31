<?php

declare(strict_types=1);

namespace DebugBar\DataCollector\PDO;

use PDO;
use PDOException;
use PDOStatement;

/**
 * A traceable PDO statement to use with Traceablepdo
 */
class TraceablePDOStatement extends PDOStatement
{
    protected TraceablePDO $pdo;

    protected array $boundParameters = [];

    /**
     * References to the variables passed to bindParam()
     */
    protected array $boundVariables = [];

    /**
     * TraceablePDOStatement constructor.
     *
     */
    protected function __construct(TraceablePDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Bind a column to a PHP variable
     *
     * @link   http://php.net/manual/en/pdostatement.bindcolumn.php
     *
     * @param mixed $column     Number of the column (1-indexed) or name of the column in the result set
     * @param mixed $param      Name of the PHP variable to which the column will be bound.
     * @param int   $type       [optional] Data type of the parameter, specified by the PDO::PARAM_*
     *                          constants.
     * @param int   $maxlen     [optional] A hint for pre-allocation.
     * @param mixed $driverdata [optional] Optional parameter(s) for the driver.
     *
     * @return bool TRUE on success or FALSE on failure.
     */
    #[\ReturnTypeWillChange]
    public function bindColumn($column, &$param, $type = null, $maxlen = null, $driverdata = null): bool
    {
        $this->boundParameters[$column] = $param;
        $args = array_merge([$column, &$param], array_slice(func_get_args(), 2));
        return parent::bindColumn(...$args);
    }

    /**
     * Binds a parameter to the specified variable name
     *
     * @link   http://php.net/manual/en/pdostatement.bindparam.php
     *
     * @param mixed $parameter      Parameter identifier. For a prepared statement using named
     *                              placeholders, this will be a parameter name of the form :name. For a prepared statement using
     *                              question mark placeholders, this will be the 1-indexed position of the parameter.
     * @param mixed $variable       Name of the PHP variable to bind to the SQL statement parameter.
     * @param int   $data_type      [optional] Explicit data type for the parameter using the PDO::PARAM_*
     *                              constants.
     * @param int   $length         [optional] Length of the data type. To indicate that a parameter is an OUT
     *                              parameter from a stored procedure, you must explicitly set the length.
     * @param mixed $driver_options [optional]
     *
     * @return bool TRUE on success or FALSE on failure.
     */
    public function bindParam(mixed $parameter, mixed &$variable, int $data_type = PDO::PARAM_STR, ?int $length = null, mixed $driver_options = null): bool
    {
        $key = $this->normalizeParameter($parameter);
        $this->boundParameters[$key] = $variable;
        $this->boundVariables[$key] = &$variable;
        $args = array_merge([$parameter, &$variable], array_slice(func_get_args(), 2));
        return parent::bindParam(...$args);
    }

    /**
     * Binds a value to a parameter
     *
     * @link   http://php.net/manual/en/pdostatement.bindvalue.php
     *
     * @param mixed $parameter Parameter identifier. For a prepared statement using named
     *                         placeholders, this will be a parameter name of the form :name. For a prepared statement using
     *                         question mark placeholders, this will be the 1-indexed position of the parameter.
     * @param mixed $value     The value to bind to the parameter.
     * @param int   $data_type [optional] Explicit data type for the parameter using the PDO::PARAM_*
     *                         constants.
     *
     * @return bool TRUE on success or FALSE on failure.
     */
    public function bindValue(mixed $parameter, mixed $value, int $data_type = PDO::PARAM_STR): bool
    {
        $key = $this->normalizeParameter($parameter);
        $this->boundParameters[$key] = $value;
        unset($this->boundVariables[$key]);
        return parent::bindValue(...func_get_args());
    }

    /**
     * Executes a prepared statement
     *
     * @link   http://php.net/manual/en/pdostatement.execute.php
     *
     * @param ?array $input_parameters [optional] An array of values with as many elements as there
     *                                 are bound parameters in the SQL statement being executed. All values are treated as
     *                                 PDO::PARAM_STR.
     *
     * @throws PDOException
     *
     * @return bool TRUE on success or FALSE on failure.
     */
    public function execute(?array $input_parameters = null): bool
    {
        // PDO reads the variables of bindParam() now, not when they were bound
        foreach ($this->boundVariables as $parameter => $variable) {
            $this->boundParameters[$parameter] = $variable;
        }

        $preparedId = '#' . spl_object_id($this);
        $boundParameters = $this->boundParameters;
        if (is_array($input_parameters)) {
            $boundParameters = $input_parameters;
            $this->rememberInputParameters($input_parameters);
        }

        $trace = new TracedStatement($this->queryString, $boundParameters, $preparedId);
        $trace->start();

        $ex = null;
        $result = false;
        try {
            $result = parent::execute($input_parameters);
        } catch (PDOException $e) {
            $ex = $e;
        }

        if ($ex === null && $result === false && $this->pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            $error = $this->errorInfo();
            $ex = new PDOException($error[2], (int) $error[0]);
        }

        $trace->end($ex, $this->rowCount());
        $this->pdo->addExecutedStatement($trace);

        if ($this->pdo->getAttribute(PDO::ATTR_ERRMODE) === PDO::ERRMODE_EXCEPTION && $ex !== null) {
            throw $ex;
        }
        return $result;
    }

    /**
     * PDO drops all earlier bindings when execute() gets an array, and uses the
     * values of the array again when the next execute() is called without one
     */
    protected function rememberInputParameters(array $input_parameters): void
    {
        $this->boundVariables = [];
        $this->boundParameters = [];

        foreach ($input_parameters as $parameter => $value) {
            // The array is 0-indexed, unlike bindValue() and bindParam()
            $key = is_int($parameter) ? $parameter + 1 : $this->normalizeParameter($parameter);
            $this->boundParameters[$key] = $value;
        }
    }

    /**
     * PDO treats "name" and ":name" as the same parameter
     */
    protected function normalizeParameter(mixed $parameter): mixed
    {
        return is_string($parameter) && !str_starts_with($parameter, ':') ? ':' . $parameter : $parameter;
    }
}
