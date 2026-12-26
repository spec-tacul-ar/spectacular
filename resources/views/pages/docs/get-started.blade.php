<x-layout.docs title="Create a specification with your agent">
    <article class="prose">
        <h1>Create a specification with your agent</h1>

        <p>Choose the <a href="#your-first-project">interview</a> or the <a href="#existing-codebase">codebase walkthrough</a>. Both examples use a new project called Restaurant Orders. Substitute your product name. To try an existing example instead, <a href="/docs/use-cases#demo">use Lucia’s Restaurant</a>.</p>

        <h2 id="your-first-project">Start with an idea</h2>

        <pre><code>I’m building an app for a restaurant. Waiters send orders to the kitchen and managers can cancel them.

Create Restaurant Orders in Spectacular. Interview me one question at a time, starting with how a manager confirms a cancellation. Save the product context, roles and features as we talk. Draft requirements with observable acceptance criteria and save unanswered questions as unknowns.

Show me the first story before moving on. Leave the code alone.</code></pre>

        <p>Look for a draft such as <em>Managers can cancel orders</em> under <em>Orders</em>. When the agent asks about confirmation, <a href="#decision">give it the rule</a>.</p>

        <h2 id="existing-codebase">Turn an existing codebase into a spec</h2>

        <p>Open the repository in your coding agent. Pick a journey a customer could demonstrate. For a large application, work through one feature at a time so you can check the agent’s interpretation early.</p>

        <pre><code>Turn this codebase into a functional specification in Spectacular. Find Restaurant Orders or create it if it doesn’t exist. If several projects match, ask me which to use.

Start with order cancellation. Trace the user interface through permissions, application logic and tests. Explain who can do what, when it fails and what each person sees. Include cases where two people act on the same order.

Read the project before writing. Reuse existing roles and features. Save uncovered behaviours as draft requirements with observable criteria. Cite relevant relative file paths or test names in the description. Where evidence conflicts, add an unknown. Preserve agreed rules and leave readiness and verification alone.

Summarise what you saved, what you couldn’t establish and which journey to cover next. Leave the code unchanged.</code></pre>

        <p>If the code cancels an order as soon as a manager clicks a button, ask whether that’s intentional. A test can tell you what happens today. The restaurant manager can tell you whether to keep it.</p>

        <h2 id="decision">Record a decision</h2>

        <pre><code>In Restaurant Orders, managers must confirm cancellation. Update the draft “Managers can cancel orders” and resolve the question about confirmation. Add criteria for both choices. Confirming cancels the order. Dismissing the prompt leaves the order unchanged. Keep the evidence and any other decisions intact.</code></pre>

        <p>Read the draft back to the manager. Once the wording is agreed, ask the agent to release it for implementation.</p>

        <pre><code>I approve the wording of “Managers can cancel orders” in Restaurant Orders. Clear the draft flag on that requirement only. Leave the criteria unchecked until we have evidence.</code></pre>

        <h2 id="handoff">Continue in a fresh chat</h2>

        <pre><code>Read Restaurant Orders in Spectacular. Implement “Managers can cancel orders” if it’s open and no unresolved decision affects it. Test each criterion, mark the ones you can demonstrate ready in Spectacular and show me the evidence. Leave verification to me.</code></pre>

        <p>The next agent can work from the saved decision without the interview transcript. <a href="/docs/use-cases#workflow">Review the results and record sign-off</a>.</p>

        <p>Running your own installation? See the <a href="/docs/self-hosting#self-hosting" id="self-hosting">self-hosting guide</a> for <a href="/docs/self-hosting#settings" id="settings">settings</a> and <a href="/docs/self-hosting#real-time" id="real-time">real-time collaboration</a>.</p>
    </article>

    <x-docs.next-link href="/docs/use-cases">Use cases and prompts</x-docs.next-link>
</x-layout.docs>
