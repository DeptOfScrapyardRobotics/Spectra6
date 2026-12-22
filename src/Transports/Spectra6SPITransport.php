<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6\Transports;

use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Exception;
use GeneralPurposeIO\Contracts\Core\GPIOLevelException;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\Digital\DigitalOutTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;
use GeneralPurposeIO\Contracts\SPI\SPITransport;
use GeneralPurposeIO\NutsAndBolts\TransactionRunner;

/** 4-wire SPI: DC low for the command byte, high for its parameters and frame data; RST, BUSY (active low), optional PWR. */
class Spectra6SPITransport extends Spectra6DataTransport
{
    public function __construct(
        protected SPITransport $transport,
        protected DigitalOutTransport $dc,
        protected DigitalOutTransport $rst,
        protected DigitalInTransport $busy,
        protected ?DigitalOutTransport $pwr = null,
        int $max_packet_size = 4096,
    ) {
        parent::__construct($max_packet_size);
    }

    public function busy(): bool
    {
        return ! $this->busy->read();
    }

    public function power(bool $on): void
    {
        $this->pwr?->write($on);
    }

    /** Release the pins. The bus connection belongs to its driver and stays open. */
    public function close(): void
    {
        $this->dc->close();
        $this->rst->close();
        $this->busy->close();
        $this->pwr?->close();
    }

    protected function perform(Transaction $transaction): TransactionOutcome
    {
        try {
            return TransactionRunner::run($this->transport, $transaction);
        } catch (GPIOLevelException $refusal) {
            throw Spectra6Exception::busCannotSend($this->transport::class, $refusal);
        }
    }

    protected function frameCommand(Transaction $transaction, int $register): void
    {
        $transaction->line($this->dc, false)->write(chr($register));
    }

    protected function frameData(Transaction $transaction, array $packets): void
    {
        $transaction->line($this->dc, true);

        foreach ($packets as $packet) {
            $transaction->write($packet);
        }
    }

    /** RES# high 20 ms, low 2 ms, high 20 ms, as the panel vendor drives it. */
    protected function frameReset(Transaction $transaction): void
    {
        $transaction
            ->line($this->rst, true)->wait(20_000)
            ->line($this->rst, false)->wait(2_000)
            ->line($this->rst, true)->wait(20_000);
    }
}
