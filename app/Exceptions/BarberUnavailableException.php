<?php

namespace App\Exceptions;

/**
 * The slot is fine; THAT barber is not.
 *
 * A subclass of SlotUnavailableException so every existing caller that
 * catches a slot refusal keeps catching this one too — a new way for an
 * assignment to be refused must not slip past a handler as a 500.
 *
 * It exists because the two refusals need different words. "Already booked at
 * this time" is wrong when the truth is "Omar is not working that day", and a
 * manager told the wrong one goes looking for a booking that is not there.
 */
class BarberUnavailableException extends SlotUnavailableException
{
}
