<?php

namespace EightPoints\Bundle\GuzzleBundle\Log;

class LogMessage
{
    /** @var string */
    protected $message;

    /** @var string */
    protected $level;

    protected ?LogRequest $request = null;

    protected ?LogResponse $response = null;

    /**
     * @todo 10.0: move the total time into TransferTimings (with empty phases when there are no cURL stats), remove this
     *       property and setTransferTime(), and keep getTransferTime() as a shortcut to the total time.
     *       Then one Logger method can replace addTransferTimeByRequestId() and addTransferTimingsByRequestId().
     */
    protected ?float $transferTime = null;

    protected ?TransferTimings $transferTimings = null;

    protected ?string $curlCommand = null;

    /**
     * @param string $message
     */
    public function __construct($message)
    {
        $this->message = $message;
    }

    /**
     * Set log level
     *
     * @param string $level
     */
    public function setLevel($level): void
    {
        $this->level = $level;
    }

    /**
     * Returning log level
     *
     * @return string
     */
    public function getLevel()
    {
        return $this->level;
    }

    /**
     * Returning log message
     *
     * @return string
     */
    public function getMessage()
    {
        return $this->message;
    }

    public function setRequest(LogRequest $value): void
    {
        $this->request = $value;
    }

    public function getRequest(): ?LogRequest
    {
        return $this->request;
    }

    public function setResponse(LogResponse $value): void
    {
        $this->response = $value;
    }

    public function getResponse(): ?LogResponse
    {
        return $this->response;
    }

    public function getTransferTime(): ?float
    {
        return $this->transferTime;
    }

    public function setTransferTime(?float $transferTime): void
    {
        $this->transferTime = $transferTime;
    }

    public function getTransferTimings(): ?TransferTimings
    {
        return $this->transferTimings;
    }

    public function setTransferTimings(?TransferTimings $transferTimings): void
    {
        $this->transferTimings = $transferTimings;
    }

    public function getCurlCommand(): ?string
    {
        return $this->curlCommand;
    }

    public function setCurlCommand(string $curlCommand): void
    {
        $this->curlCommand = $curlCommand;
    }
}
