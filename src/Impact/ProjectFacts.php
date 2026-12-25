<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Php\CallGraph;

/**
 * What impact reads from the code of the project once per run, to follow a change past the
 * graph: the calls, the models by the classes their casts name, the methods that read config,
 * the views with the methods that render them, the code Laravel runs of each component, and
 * the code the PHP of each view may run.
 */
final readonly class ProjectFacts
{
    /**
     * @param CallGraph $calls the calls of the project, which take a change to the actions
     *                         that run it
     * @param CastedModels $casted the models by the enums and cast classes their casts name
     * @param ConfigReaders $config the methods that read config; read only for a change to a
     *                              config value
     * @param Views $views the views and the methods that render them; read only for a change to
     *                     a view, or to code a component runs
     * @param Components $components the component classes and the code Laravel runs of each as
     *                               a view renders it; read only for a change to code
     * @param ViewCalls $viewCalls the methods of the project the views call and the code each
     *                             may run; read only for a change to code
     */
    public function __construct(
        public CallGraph $calls,
        public CastedModels $casted,
        public ConfigReaders $config = new ConfigReaders(),
        public Views $views = new Views(),
        public Components $components = new Components(),
        public ViewCalls $viewCalls = new ViewCalls(),
    ) {}
}
