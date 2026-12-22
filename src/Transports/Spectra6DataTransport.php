<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6\Transports;

use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Exception;
use GeneralPurposeIO\Contracts\IntegratedCircuits\DataCommander;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;

/**
 * Commands and frame bytes to the panel, its reset line, and its BUSY line (low while busy). A command and everything
 * that belongs to it is one transaction, and what the bus refuses throws. SPI has no acknowledge, so a missing panel
 * shows up as BUSY never rising, not as a refused write.
 */
abstract class Spectra6DataTransport implements DataCommander
{
    public function __construct(
        protected int $max_packet_size
    ) {
        $this->maxPacketSize($max_packet_size);
    }

    /** @throws Spectra6Exception when the transaction cannot be performed at all */
    abstract protected function perform(Transaction $transaction): TransactionOutcome;

    abstract protected function frameCommand(Transaction $transaction, int $register): void;

    /** @param  list<string>  $packets */
    abstract protected function frameData(Transaction $transaction, array $packets): void;

    abstract protected function frameReset(Transaction $transaction): void;

    /** True while the controller holds BUSY low. */
    abstract public function busy(): bool;

    /** Switch the panel's supply, where the board has a power-enable line. */
    abstract public function power(bool $on): void;
    abstract public function close(): void;

    /**
     * @param  list<int>|string  $command_data  its parameters, or a whole frame
     * @return int the bytes sent: the command and its parameters
     *
     * @throws Spectra6Exception when the bus refuses it
     */
    public function command(int $register, array|string $command_data = []): int
    {
        $parameters = is_array($command_data) ? pack('C*', ...$command_data) : $command_data;
        $transaction = new Transaction;
        $this->frameCommand($transaction, $register);

        if ($parameters !== '') {
            $this->frameData($transaction, str_split($parameters, $this->max_packet_size));
        }

        $this->run(sprintf('command 0x%02X', $register), $transaction);

        return 1 + strlen($parameters);
    }

    public function data(array|string $data = []): void
    {
        $bytes = is_array($data) ? pack('C*', ...$data) : $data;

        if ($bytes !== '') {
            $transaction = new Transaction;
            $this->frameData($transaction, str_split($bytes, $this->max_packet_size));
            $this->run('data', $transaction);
        }
    }

    /** Pulse the hardware reset line. */
    public function reset(): void
    {
        $transaction = new Transaction;
        $this->frameReset($transaction);
        $this->run('reset', $transaction);
    }

    /** Bytes per data packet; SPI adapters split a longer write into the bus's own message size. */
    public function maxPacketSize(int $size): static
    {
        if ($size < 1) {
            throw Spectra6Exception::invalidPacketSize($size);
        }

        $this->max_packet_size = $size;

        return $this;
    }

    private function run(string $what, Transaction $transaction): void
    {
        if (! $this->perform($transaction)->completed) {
            throw Spectra6Exception::writeFailed($what);
        }
    }
}
