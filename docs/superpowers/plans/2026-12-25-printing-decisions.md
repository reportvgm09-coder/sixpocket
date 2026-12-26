# Printed bills and kitchen slips: calls made while building

| Call | Cost if wrong |
|---|---|
| Print settings ask Electron for the printer's own paper size; without that it lays the page out on a full sheet. The 80 mm size comes from the Windows driver (setup guide, step 5). | Wrong paper size until the driver is set. |
| The reprint button reads "Print kitchen slip again", as in the approved mockup, not "Print again". | One label. |
| "Not sent to the kitchen" also shows above the pay buttons, since the send box can scroll out of view. | One extra line. |
| A print that gets no answer in 15 seconds counts as failed. | A job that prints late could be printed twice after Try again. |
| Test fixtures: the demo menu's Water moved to a "Bottles" category that isn't sent to the kitchen. | None: demo data only. |

Final review: self-review (no subagent).
