"""Converts database/munda_fresh.sql (MySQL) into an SQLite file so the tests can run without a MySQL server."""
import re,sys,sqlite3,os
s=open(sys.argv[1]).read()
s=re.sub(r'^SET .*?;\n','',s,flags=re.M)
s=re.sub(r'(\w+) INT NOT NULL AUTO_INCREMENT,', r'\1 INTEGER PRIMARY KEY AUTOINCREMENT,', s)
s=re.sub(r',\n  PRIMARY KEY \(id\)', '', s)
s=re.sub(r',\n  (?:UNIQUE )?KEY \w+ (\([^)]*\))', lambda m: (',\n  UNIQUE '+m.group(1)) if 'UNIQUE' in m.group(0) else '', s)
s=re.sub(r'\) ENGINE=[^;]*;', ');', s)
db=sys.argv[2]
if os.path.exists(db): os.remove(db)
c=sqlite3.connect(db); c.executescript("PRAGMA foreign_keys=ON;"+s); print("ok", c.execute("select count(*) from products").fetchone())
