rm -f go.sum
go clean -modcache
go mod tidy

### run directly
go run .


### build and run 
go build -o hazards-api .
./hazards-api
