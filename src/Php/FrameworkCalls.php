<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * The calls through which code asks the framework for objects, fetches objects through it,
 * hands it objects to run and closures to keep, and the properties through which it reads
 * objects the framework gives, which the call graph follows although no call in the code
 * shows where they lead. One object carries every such vocabulary, so reading the code of a
 * method takes it whole.
 */
interface FrameworkCalls extends ContainerRequests, Dispatches, FetchedObjects, KeptClosures, FrameworkProperties {}
